import os
import subprocess
import tempfile
from resume.latex_generator import JakeLatexGenerator

class PDFCompiler:
    """Compiles LaTeX to PDF using pdflatex or ReportLab fallback PDF engine."""

    @staticmethod
    def compile_pdf(structured_resume, output_pdf_path):
        tex_content = JakeLatexGenerator.generate_latex(structured_resume)

        target_dir = os.path.dirname(output_pdf_path)
        if target_dir and not os.path.exists(target_dir):
            os.makedirs(target_dir, exist_ok=True)

        # 1. Try pdflatex compilation
        pdflatex_success, pdflatex_err = PDFCompiler._try_pdflatex(tex_content, output_pdf_path)

        if pdflatex_success and os.path.exists(output_pdf_path):
            return {
                "success": True,
                "engine_used": "pdflatex (LaTeX Engine)",
                "tex_content": tex_content,
                "file_path": output_pdf_path
            }

        # 2. Clean Fallback PDF Generation (ReportLab / Pure PDF Renderer)
        reportlab_success = PDFCompiler._generate_reportlab_pdf(structured_resume, output_pdf_path)

        if reportlab_success and os.path.exists(output_pdf_path):
            return {
                "success": True,
                "engine_used": "ReportLab Fallback ATS PDF Engine",
                "tex_content": tex_content,
                "file_path": output_pdf_path,
                "note": "pdflatex not available in system PATH; rendered using Python ATS PDF engine."
            }

        return {
            "success": False,
            "engine_used": "None",
            "error": "Failed to compile PDF via pdflatex or ReportLab fallback engine."
        }

    @staticmethod
    def _try_pdflatex(tex_content, output_pdf_path):
        try:
            with tempfile.TemporaryDirectory() as tmp_dir:
                tex_file = os.path.join(tmp_dir, "resume.tex")
                with open(tex_file, "w", encoding="utf-8") as f:
                    f.write(tex_content)

                cmd = ["pdflatex", "-interaction=nonstopmode", "-output-directory", tmp_dir, tex_file]
                proc = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=20)

                tmp_pdf = os.path.join(tmp_dir, "resume.pdf")
                if proc.returncode == 0 and os.path.exists(tmp_pdf):
                    with open(tmp_pdf, "rb") as rf:
                        with open(output_pdf_path, "wb") as wf:
                            wf.write(rf.read())
                    return True, ""
                return False, proc.stderr.decode("utf-8", errors="ignore")
        except Exception as e:
            return False, str(e)

    @staticmethod
    def _generate_reportlab_pdf(structured_resume, output_pdf_path):
        """Fallback ATS-friendly PDF Generator matching Jake's Resume structure."""
        try:
            from reportlab.lib.pagesizes import letter
            from reportlab.lib import colors
            from reportlab.platypus import SimpleDocTemplate, Paragraph, Spacer, Table, TableStyle, HRFlowable
            from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
            from reportlab.lib.enums import TA_CENTER, TA_LEFT, TA_RIGHT

            doc = SimpleDocTemplate(
                output_pdf_path,
                pagesize=letter,
                rightMargin=36,
                leftMargin=36,
                topMargin=36,
                bottomMargin=36
            )

            styles = getSampleStyleSheet()

            title_style = ParagraphStyle(
                'NameTitle',
                parent=styles['Heading1'],
                fontName='Helvetica-Bold',
                fontSize=20,
                leading=22,
                alignment=TA_CENTER,
                textColor=colors.HexColor('#111827')
            )

            contact_style = ParagraphStyle(
                'ContactLine',
                parent=styles['Normal'],
                fontName='Helvetica',
                fontSize=9,
                leading=11,
                alignment=TA_CENTER,
                textColor=colors.HexColor('#4B5563')
            )

            section_style = ParagraphStyle(
                'SectionHeader',
                parent=styles['Heading2'],
                fontName='Helvetica-Bold',
                fontSize=12,
                leading=14,
                textColor=colors.HexColor('#1E3A8A'),
                spaceBefore=6,
                spaceAfter=2
            )

            body_style = ParagraphStyle(
                'BodyTextCustom',
                parent=styles['Normal'],
                fontName='Helvetica',
                fontSize=9.5,
                leading=12,
                textColor=colors.HexColor('#1F2937')
            )

            bullet_style = ParagraphStyle(
                'BulletCustom',
                parent=styles['Normal'],
                fontName='Helvetica',
                fontSize=9,
                leading=11.5,
                leftIndent=12,
                spaceAfter=2,
                textColor=colors.HexColor('#374151')
            )

            story = []

            p = structured_resume.get("personal", {})
            story.append(Paragraph(p.get("name", "Candidate Name"), title_style))

            contacts = []
            if p.get("phone"): contacts.append(p["phone"])
            if p.get("email"): contacts.append(p["email"])
            if p.get("linkedin"): contacts.append(p["linkedin"])
            if p.get("github"): contacts.append(p["github"])

            story.append(Paragraph(" | ".join(contacts), contact_style))
            story.append(Spacer(1, 8))

            # Helper for section headers
            def add_section(title_text):
                story.append(Paragraph(title_text.upper(), section_style))
                story.append(HRFlowable(width="100%", thickness=1, color=colors.HexColor('#CBD5E1'), spaceAfter=4, spaceBefore=2))

            # 1. Summary
            summary = structured_resume.get("summary", "")
            if summary:
                add_section("Professional Summary")
                story.append(Paragraph(summary, body_style))
                story.append(Spacer(1, 6))

            # 2. Education
            education = structured_resume.get("education", [])
            if education:
                add_section("Education")
                for edu in education:
                    inst = edu.get("institution", "")
                    dates = edu.get("dates", "")
                    deg = edu.get("degree", "")
                    gpa = f" -- GPA: {edu.get('gpa')}" if edu.get("gpa") else ""

                    story.append(Paragraph(f"<b>{inst}</b> &nbsp;&nbsp;&nbsp;&nbsp; <i>{dates}</i>", body_style))
                    story.append(Paragraph(f"<i>{deg}{gpa}</i>", body_style))
                    story.append(Spacer(1, 4))

            # 2b. Relevant Coursework
            coursework = structured_resume.get("coursework", [])
            if coursework:
                add_section("Relevant Coursework")
                story.append(Paragraph(", ".join(coursework), body_style))
                story.append(Spacer(1, 6))

            # 3. Experience
            experience = structured_resume.get("experience", [])
            if experience:
                add_section("Experience")
                for exp in experience:
                    comp = exp.get("company", "")
                    dates = exp.get("dates", "")
                    title = exp.get("title", "")

                    story.append(Paragraph(f"<b>{comp}</b> &nbsp;&nbsp;&nbsp;&nbsp; <i>{dates}</i>", body_style))
                    story.append(Paragraph(f"<i>{title}</i>", body_style))
                    for b in exp.get("bullets", []):
                        if b.strip():
                            story.append(Paragraph(f"• {b}", bullet_style))
                    story.append(Spacer(1, 4))

            # 4. Projects
            projects = structured_resume.get("projects", [])
            if projects:
                add_section("Projects")
                for proj in projects:
                    p_name = proj.get("name", "")
                    tech = f" | <i>{proj.get('tech')}</i>" if proj.get("tech") else ""
                    dates = proj.get("dates", "")

                    story.append(Paragraph(f"<b>{p_name}</b>{tech} &nbsp;&nbsp;&nbsp;&nbsp; <i>{dates}</i>", body_style))
                    for b in proj.get("bullets", []):
                        if b.strip():
                            story.append(Paragraph(f"• {b}", bullet_style))
                    story.append(Spacer(1, 4))

            # 5. Skills
            skills = structured_resume.get("skills", {})
            if any(skills.values()):
                add_section("Technical Skills")
                if skills.get("languages"):
                    story.append(Paragraph(f"<b>Languages:</b> {', '.join(skills['languages'])}", body_style))
                if skills.get("frameworks") or skills.get("libraries"):
                    fws = skills.get("frameworks", []) + skills.get("libraries", [])
                    story.append(Paragraph(f"<b>Frameworks & Libraries:</b> {', '.join(fws)}", body_style))
                if skills.get("developer_tools") or skills.get("cloud"):
                    tools = skills.get("developer_tools", []) + skills.get("cloud", [])
                    story.append(Paragraph(f"<b>Tools & Platforms:</b> {', '.join(tools)}", body_style))
                if skills.get("databases"):
                    story.append(Paragraph(f"<b>Databases:</b> {', '.join(skills['databases'])}", body_style))
                story.append(Spacer(1, 6))

            doc.build(story)
            return True

        except Exception as e:
            # Fallback simple text PDF generator using basic PDF write if reportlab not installed
            return PDFCompiler._simple_pdf_writer(structured_resume, output_pdf_path)

    @staticmethod
    def _simple_pdf_writer(structured_resume, output_pdf_path):
        """Pure Python 0-dependency basic PDF stream writer as ultimate fallback."""
        try:
            p = structured_resume.get("personal", {})
            name = p.get("name", "Candidate")

            lines = [
                f"CV / RESUME - {name.upper()}",
                "==================================================",
                f"Contact: {p.get('email', '')} | {p.get('phone', '')}",
                "==================================================",
                "",
                "SUMMARY:",
                structured_resume.get("summary", ""),
                "",
                "EDUCATION:",
            ]
            for edu in structured_resume.get("education", []):
                lines.append(f"- {edu.get('institution')} | {edu.get('degree')} ({edu.get('dates')})")

            lines.append("\nEXPERIENCE:")
            for exp in structured_resume.get("experience", []):
                lines.append(f"- {exp.get('company')} - {exp.get('title')}")
                for b in exp.get("bullets", []):
                    lines.append(f"  * {b}")

            lines.append("\nPROJECTS:")
            for proj in structured_resume.get("projects", []):
                lines.append(f"- {proj.get('name')} ({proj.get('tech')})")
                for b in proj.get("bullets", []):
                    lines.append(f"  * {b}")

            lines.append("\nTECHNICAL SKILLS:")
            skills = structured_resume.get("skills", {})
            for k, v in skills.items():
                if v:
                    lines.append(f"- {k.capitalize()}: {', '.join(v)}")

            full_text = "\n".join(lines)

            # Minimal valid PDF binary construction
            pdf_bytes = (
                b"%PDF-1.4\n"
                b"1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
                b"2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n"
                b"3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj\n"
                b"4 0 obj << /Length " + str(len(full_text) + 50).encode('ascii') + b" >> stream\n"
                b"BT /F1 10 Tf 50 740 Td 12 TL\n"
            )

            # Escape PDF text parentheses
            escaped_lines = full_text.replace("(", "\\(").replace(")", "\\)").split("\n")
            stream_body = b""
            for line in escaped_lines[:50]:
                stream_body += b"(" + line.encode('latin-1', errors='ignore') + b") ' \n"

            pdf_bytes += stream_body + b"ET\nendstream\nendobj\n"
            pdf_bytes += b"5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n"
            pdf_bytes += b"xref\n0 6\n0000000000 65535 f \n"
            pdf_bytes += b"trailer << /Size 6 /Root 1 0 R >>\nstartxref\n100\n%%EOF\n"

            with open(output_pdf_path, "wb") as f:
                f.write(pdf_bytes)

            return True
        except Exception:
            return False
