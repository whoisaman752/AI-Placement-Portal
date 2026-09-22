import os
import io
import re
import zipfile
import xml.etree.ElementTree as ET

# Optional imports for advanced PDF/DOCX parsing
try:
    from pypdf import PdfReader
    HAS_PYPDF = True
except ImportError:
    HAS_PYPDF = False

try:
    from docx import Document
    HAS_DOCX = True
except ImportError:
    HAS_DOCX = False


class ResumeExtractor:
    """Extracts raw text from PDF and DOCX resume files with automatic fallbacks."""

    @staticmethod
    def extract_from_pdf(file_source):
        """Extract text from PDF file or bytes."""
        text = ""

        # Try pypdf first if available
        if HAS_PYPDF:
            try:
                if isinstance(file_source, (str, os.PathLike)):
                    reader = PdfReader(file_source)
                else:
                    reader = PdfReader(io.BytesIO(file_source))

                for page in reader.pages:
                    page_text = page.extract_text()
                    if page_text:
                        text += page_text + "\n"
                if text.strip():
                    return ResumeExtractor.clean_raw_text(text)
            except Exception:
                pass  # Fall through to raw text extraction

        # Fallback raw PDF stream reader
        try:
            if isinstance(file_source, (str, os.PathLike)):
                with open(file_source, 'rb') as f:
                    content = f.read()
            else:
                content = file_source

            # Decode printable strings and stream text
            raw_text = content.decode('latin-1', errors='ignore')
            # Find text inside PDF text objects (BT ... ET)
            text_blocks = re.findall(r'BT\s*(.*?)\s*ET', raw_text, re.DOTALL)
            extracted = []
            for block in text_blocks:
                # Find strings inside parentheses (Tj or TJ commands)
                strings = re.findall(r'\((.*?)\)\s*T[jJ]', block)
                if strings:
                    extracted.append(" ".join(strings))

            if extracted:
                text = "\n".join(extracted)
            else:
                # Last fallback regex for plain strings
                words = re.findall(r'[a-zA-Z0-9\.,@\-\+/]{2,}', raw_text)
                text = " ".join(words)
        except Exception as e:
            raise ValueError(f"Failed to parse PDF: {str(e)}")

        return ResumeExtractor.clean_raw_text(text)

    @staticmethod
    def extract_from_docx(file_source):
        """Extract text from DOCX file or bytes."""
        text = ""

        # Try python-docx first if available
        if HAS_DOCX:
            try:
                if isinstance(file_source, (str, os.PathLike)):
                    doc = Document(file_source)
                else:
                    doc = Document(io.BytesIO(file_source))

                for paragraph in doc.paragraphs:
                    if paragraph.text:
                        text += paragraph.text + "\n"

                for table in doc.tables:
                    for row in table.rows:
                        row_text = " | ".join(cell.text.strip() for cell in row.cells if cell.text.strip())
                        if row_text:
                            text += row_text + "\n"

                if text.strip():
                    return ResumeExtractor.clean_raw_text(text)
            except Exception:
                pass  # Fall through to zipfile XML extraction

        # Fallback DOCX zipfile XML parser (preserve paragraph breaks)
        try:
            if isinstance(file_source, (str, os.PathLike)):
                z = zipfile.ZipFile(file_source)
            else:
                z = zipfile.ZipFile(io.BytesIO(file_source))

            xml_content = z.read('word/document.xml')
            tree = ET.fromstring(xml_content)

            paragraphs = []
            for para in tree.iter():
                if not para.tag.endswith('}p'):
                    continue
                parts = []
                for elem in para.iter():
                    if elem.tag.endswith('}t') and elem.text:
                        parts.append(elem.text)
                    elif elem.tag.endswith('}tab') and elem.text:
                        parts.append('\t')
                line = ''.join(parts).strip()
                if line:
                    paragraphs.append(line)

            text = "\n".join(paragraphs)
        except Exception as e:
            raise ValueError(f"Failed to parse DOCX: {str(e)}")

        return ResumeExtractor.clean_raw_text(text)

    @staticmethod
    def extract(file_source, filename):
        """Extract text based on file extension."""
        ext = os.path.splitext(filename)[1].lower()
        if ext == ".pdf":
            return ResumeExtractor.extract_from_pdf(file_source)
        elif ext in [".docx", ".doc"]:
            return ResumeExtractor.extract_from_docx(file_source)
        else:
            raise ValueError(f"Unsupported file format: {ext}. Only PDF and DOCX files are supported.")

    @staticmethod
    def clean_raw_text(text):
        """Basic text cleanup for extracted content."""
        if not text:
            return ""
        text = text.replace("\xa0", " ").replace("\r\n", "\n").replace("\r", "\n")
        text = text.replace("&amp;", "&").replace("\u2022", "\n• ")
        text = re.sub(r'\n{3,}', '\n\n', text)
        return text.strip()

    @staticmethod
    def is_garbage_text(text):
        """Detect low-quality extraction output (e.g. raw PDF binary fallback)."""
        if not text or len(text.strip()) < 40:
            return True
        sample = text[:500].lower()
        if sample.startswith("%pdf") or sample.startswith("pdf-"):
            return True
        readable = len(re.findall(r'[a-zA-Z]{2,}', text))
        if readable < max(20, len(text) * 0.05):
            return True
        resume_markers = ("experience", "education", "skills", "project", "summary", "email", "phone")
        if len(text) > 400 and not any(m in text.lower() for m in resume_markers):
            return True
        return False
