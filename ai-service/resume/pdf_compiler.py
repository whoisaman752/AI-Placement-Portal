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
    def _xml_esc(s):
        """Safely escape text for ReportLab XML/HTML Paragraph markup."""
        if not s:
            return ""
        return str(s).replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;")

    @staticmethod
    def _build_reportlab_story(structured_resume, pass_num):
        """Build ReportLab flowables for Jake's Resume conforming to pass parameters."""
        from reportlab.lib import colors
        from reportlab.platypus import Paragraph, Spacer, Table, TableStyle, HRFlowable
        from reportlab.lib.styles import ParagraphStyle
        from reportlab.lib.enums import TA_CENTER, TA_LEFT, TA_RIGHT
        from resume.structurer import ResumeStructurer

        xml_esc = PDFCompiler._xml_esc

        # Compaction settings based on pass number
        if pass_num == 1:
            font_size = 9.0
            body_leading = 11.0
            bullet_font = 8.5
            bullet_leading = 10.5
            sec_spacer = 4.0
            sub_spacer = 3.0
            max_exp = 3
            max_exp_bullets = 3
            max_proj = 3
            max_proj_bullets = 3
            include_summary = True
        elif pass_num == 2:
            font_size = 8.5
            body_leading = 10.5
            bullet_font = 8.0
            bullet_leading = 10.0
            sec_spacer = 3.0
            sub_spacer = 2.0
            max_exp = 3
            max_exp_bullets = 2
            max_proj = 2
            max_proj_bullets = 2
            include_summary = False
        else:  # Pass 3: Ultra-Compact
            font_size = 8.0
            body_leading = 9.5
            bullet_font = 7.5
            bullet_leading = 9.0
            sec_spacer = 2.0
            sub_spacer = 1.5
            max_exp = 2
            max_exp_bullets = 2
            max_proj = 2
            max_proj_bullets = 2
            include_summary = False

        # Printable width: 612 - 72 = 540 pt (72% left = 388.8 pt, 28% right = 151.2 pt)
        col_widths = [388.8, 151.2]

        # Typography matching Jake Gutierrez's classic template
        title_style = ParagraphStyle(
            'NameTitle',
            fontName='Times-Bold',
            fontSize=19,
            leading=21,
            alignment=TA_CENTER,
            textColor=colors.black
        )

        contact_style = ParagraphStyle(
            'ContactLine',
            fontName='Times-Roman',
            fontSize=8.5,
            leading=11,
            alignment=TA_CENTER,
            textColor=colors.black
        )

        sec_header_style = ParagraphStyle(
            'SectionHeader',
            fontName='Times-Bold',
            fontSize=10.5,
            leading=12.0,
            alignment=TA_LEFT,
            textColor=colors.black,
            spaceBefore=sec_spacer,
            spaceAfter=1.0
        )

        body_style = ParagraphStyle(
            'BodyNormal',
            fontName='Times-Roman',
            fontSize=font_size,
            leading=body_leading,
            alignment=TA_LEFT,
            textColor=colors.black
        )

        left_bold_style = ParagraphStyle(
            'LeftBold',
            fontName='Times-Bold',
            fontSize=font_size,
            leading=body_leading,
            alignment=TA_LEFT,
            textColor=colors.black
        )

        right_date_style = ParagraphStyle(
            'RightDate',
            fontName='Times-Roman',
            fontSize=font_size,
            leading=body_leading,
            alignment=TA_RIGHT,
            textColor=colors.black
        )

        left_italic_style = ParagraphStyle(
            'LeftItalic',
            fontName='Times-Italic',
            fontSize=font_size,
            leading=body_leading,
            alignment=TA_LEFT,
            textColor=colors.black
        )

        right_loc_style = ParagraphStyle(
            'RightLoc',
            fontName='Times-Italic',
            fontSize=font_size,
            leading=body_leading,
            alignment=TA_RIGHT,
            textColor=colors.black
        )

        bullet_style = ParagraphStyle(
            'BulletCustom',
            fontName='Times-Roman',
            fontSize=bullet_font,
            leading=bullet_leading,
            leftIndent=14,
            firstLineIndent=-10,
            spaceAfter=1.0,
            textColor=colors.black
        )

        skill_row_style = ParagraphStyle(
            'SkillRow',
            fontName='Times-Roman',
            fontSize=font_size,
            leading=body_leading,
            alignment=TA_LEFT,
            spaceAfter=1.5,
            textColor=colors.black
        )

        def make_table(data_rows):
            t = Table(data_rows, colWidths=col_widths)
            t.setStyle(TableStyle([
                ('VALIGN', (0, 0), (-1, -1), 'TOP'),
                ('LEFTPADDING', (0, 0), (-1, -1), 0),
                ('RIGHTPADDING', (0, 0), (-1, -1), 0),
                ('TOPPADDING', (0, 0), (-1, -1), 0),
                ('BOTTOMPADDING', (0, 0), (-1, -1), 0.5),
            ]))
            return t

        story = []

        # 1. Header (Centered Name and Contact Line)
        p = structured_resume.get("personal", {})
        c_name = p.get("name") or "Candidate Name"
        story.append(Paragraph(xml_esc(c_name), title_style))

        contacts = []
        if p.get("phone"):
            contacts.append(xml_esc(p["phone"]))
        if p.get("email"):
            contacts.append(xml_esc(p["email"]))
        if p.get("linkedin"):
            contacts.append(xml_esc(p["linkedin"]))
        if p.get("github"):
            contacts.append(xml_esc(p["github"]))
        if p.get("portfolio"):
            contacts.append(xml_esc(p["portfolio"]))

        if contacts:
            story.append(Paragraph(" | ".join(contacts), contact_style))
        story.append(Spacer(1, sub_spacer))

        def add_section(title_text):
            story.append(Paragraph(title_text.upper(), sec_header_style))
            story.append(HRFlowable(width="100%", thickness=0.6, color=colors.black, spaceBefore=1.0, spaceAfter=sub_spacer))

        # 2. Summary (Pass 1 only)
        if include_summary and structured_resume.get("summary"):
            add_section("Professional Summary")
            story.append(Paragraph(xml_esc(structured_resume["summary"]), body_style))
            story.append(Spacer(1, sub_spacer))

        # 3. Education
        education = structured_resume.get("education", [])
        if education:
            add_section("Education")
            for edu in education[:3]:
                inst = edu.get("institution", "")
                deg = edu.get("degree", "")
                dates = edu.get("dates", "")
                loc = edu.get("location", "")
                gpa = edu.get("gpa", "")
                gpa_str = f" -- GPA: {xml_esc(gpa)}" if gpa else ""

                row1 = [
                    Paragraph(f"<b>{xml_esc(inst)}</b>", left_bold_style),
                    Paragraph(f"{xml_esc(dates)}", right_date_style)
                ]
                data_rows = [row1]

                # Guard against identical institution and degree redundant rows
                if deg and deg.strip().lower() != inst.strip().lower():
                    row2 = [
                        Paragraph(f"<i>{xml_esc(deg)}{gpa_str}</i>", left_italic_style),
                        Paragraph(f"<i>{xml_esc(loc)}</i>", right_loc_style)
                    ]
                    data_rows.append(row2)

                story.append(make_table(data_rows))
                story.append(Spacer(1, sub_spacer))

        # 4. Experience
        experience = structured_resume.get("experience", [])
        if experience:
            valid_exp = [
                exp for exp in experience
                if not ResumeStructurer._is_section_header_token(exp.get("company", ""))
                and not ResumeStructurer._is_section_header_token(exp.get("title", ""))
            ]
            if valid_exp:
                add_section("Experience")
                for exp in valid_exp[:max_exp]:
                    comp = exp.get("company", "")
                    title = exp.get("title", "")
                    dates = exp.get("dates", "")
                    loc = exp.get("location", "")

                    row1 = [
                        Paragraph(f"<b>{xml_esc(comp)}</b>", left_bold_style),
                        Paragraph(f"{xml_esc(dates)}", right_date_style)
                    ]
                    row2 = [
                        Paragraph(f"<i>{xml_esc(title)}</i>", left_italic_style),
                        Paragraph(f"<i>{xml_esc(loc)}</i>", right_loc_style)
                    ]
                    story.append(make_table([row1, row2]))

                    raw_bullets = exp.get("bullets", [])
                    clean_bullets = [
                        b for b in raw_bullets
                        if b.strip() and not ResumeStructurer._is_section_header_token(b)
                    ]
                    for b in clean_bullets[:max_exp_bullets]:
                        story.append(Paragraph(f"• {xml_esc(b)}", bullet_style))
                    story.append(Spacer(1, sub_spacer))

        # 5. Projects
        projects = structured_resume.get("projects", [])
        if projects:
            valid_proj = [
                proj for proj in projects
                if not ResumeStructurer._is_section_header_token(proj.get("name", ""))
            ]
            if valid_proj:
                add_section("Projects")
                for proj in valid_proj[:max_proj]:
                    p_name = proj.get("name", "")
                    tech = proj.get("tech", "")
                    dates = proj.get("dates", "")

                    tech_part = f" | <i>{xml_esc(tech)}</i>" if tech else ""
                    row1 = [
                        Paragraph(f"<b>{xml_esc(p_name)}</b>{tech_part}", left_bold_style),
                        Paragraph(f"{xml_esc(dates)}", right_date_style)
                    ]
                    story.append(make_table([row1]))

                    raw_bullets = proj.get("bullets", [])
                    clean_bullets = [
                        b for b in raw_bullets
                        if b.strip() and not ResumeStructurer._is_section_header_token(b)
                    ]
                    for b in clean_bullets[:max_proj_bullets]:
                        story.append(Paragraph(f"• {xml_esc(b)}", bullet_style))
                    story.append(Spacer(1, sub_spacer))

        # 6. Technical Skills
        skills = structured_resume.get("skills", {})
        if any(skills.values()):
            add_section("Technical Skills")
            if skills.get("languages"):
                story.append(Paragraph(f"<b>Languages:</b> {xml_esc(', '.join(skills['languages']))}", skill_row_style))
            if skills.get("frameworks") or skills.get("libraries"):
                fws = skills.get("frameworks", []) + skills.get("libraries", [])
                story.append(Paragraph(f"<b>Frameworks:</b> {xml_esc(', '.join(fws))}", skill_row_style))
            if skills.get("developer_tools") or skills.get("tools") or skills.get("cloud"):
                dev_tools = skills.get("developer_tools", []) + skills.get("tools", []) + skills.get("cloud", [])
                story.append(Paragraph(f"<b>Developer Tools:</b> {xml_esc(', '.join(dev_tools))}", skill_row_style))
            if skills.get("databases"):
                story.append(Paragraph(f"<b>Databases:</b> {xml_esc(', '.join(skills['databases']))}", skill_row_style))
            story.append(Spacer(1, sub_spacer))

        return story

    @staticmethod
    def _generate_reportlab_pdf(structured_resume, output_pdf_path):
        """Authentic Jake's Resume ReportLab renderer with adaptive 1-page budget optimizer."""
        try:
            import io
            import pypdf
            from reportlab.lib.pagesizes import letter
            from reportlab.platypus import SimpleDocTemplate

            # Multi-Pass Adaptive Rendering: Pass 1 -> Pass 2 -> Pass 3
            chosen_pdf_bytes = None
            for pass_num in (1, 2, 3):
                buf = io.BytesIO()
                doc = SimpleDocTemplate(
                    buf,
                    pagesize=letter,
                    rightMargin=36,
                    leftMargin=36,
                    topMargin=36,
                    bottomMargin=36
                )
                story = PDFCompiler._build_reportlab_story(structured_resume, pass_num)
                doc.build(story)
                pdf_bytes = buf.getvalue()

                try:
                    reader = pypdf.PdfReader(io.BytesIO(pdf_bytes))
                    page_count = len(reader.pages)
                    chosen_pdf_bytes = pdf_bytes
                    if page_count <= 1:
                        break
                except Exception:
                    chosen_pdf_bytes = pdf_bytes
                    break

            if chosen_pdf_bytes:
                with open(output_pdf_path, "wb") as f:
                    f.write(chosen_pdf_bytes)
                return True

            return False

        except Exception as e:
            # Fallback simple text PDF generator using basic PDF write if reportlab not installed
            return PDFCompiler._simple_pdf_writer(structured_resume, output_pdf_path)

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
