import re
from resume.skill_extractor import SkillExtractor

class ResumeStructurer:
    """Parses raw text into a structured JSON resume model."""

    @staticmethod
    def structure_resume(raw_text):
        if not raw_text:
            raw_text = ""

        personal = ResumeStructurer._extract_personal_info(raw_text)
        sections = ResumeStructurer._split_into_sections(raw_text)

        summary = sections.get("summary", "").strip()
        education = ResumeStructurer._parse_education(sections.get("education", ""))
        coursework = ResumeStructurer._parse_coursework(sections.get("education", "") + " " + sections.get("skills", ""))
        experience = ResumeStructurer._parse_experience(sections.get("experience", ""))
        projects = ResumeStructurer._parse_projects(sections.get("projects", ""))
        skills = ResumeStructurer._categorize_skills(raw_text)
        leadership = ResumeStructurer._parse_leadership(sections.get("leadership", ""))
        certifications = ResumeStructurer._parse_certifications(sections.get("certifications", ""))

        return {
            "personal": personal,
            "summary": summary,
            "education": education,
            "coursework": coursework,
            "experience": experience,
            "projects": projects,
            "skills": skills,
            "leadership": leadership,
            "certifications": certifications
        }

    @staticmethod
    def _extract_personal_info(text):
        lines = [line.strip() for line in text.splitlines() if line.strip()]
        name = lines[0] if lines else "Candidate"
        if re.search(r'resume|curriculum|cv|page|profile', name, re.IGNORECASE) and len(lines) > 1:
            name = lines[1]

        # Name formatting sanity check
        if len(name) > 60 or '@' in name or 'http' in name or re.search(r'\d', name):
            name = "Candidate Name"

        # Email
        email_match = re.search(r'\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b', text)
        email = email_match.group(0) if email_match else ""

        # Phone
        phone_match = re.search(r'(\+?\d{1,3}[-.\s]?)?\(?\d{3}\)?[-.\s]?\d{3}[-.\s]?\d{4}', text)
        phone = phone_match.group(0) if phone_match else ""

        # LinkedIn
        linkedin_match = re.search(r'(linkedin\.com/in/[a-zA-Z0-9_-]+)', text, re.IGNORECASE)
        linkedin = linkedin_match.group(0) if linkedin_match else ""

        # GitHub
        github_match = re.search(r'(github\.com/[a-zA-Z0-9_-]+)', text, re.IGNORECASE)
        github = github_match.group(0) if github_match else ""

        # Portfolio
        portfolio_match = re.search(r'https?://[^\s,]+', text)
        portfolio = ""
        if portfolio_match:
            url = portfolio_match.group(0)
            if 'linkedin' not in url and 'github' not in url:
                portfolio = url

        return {
            "name": name,
            "email": email,
            "phone": phone,
            "linkedin": linkedin,
            "github": github,
            "portfolio": portfolio,
            "location": ""
        }

    @staticmethod
    def _split_into_sections(text):
        headers_pattern = r'\n\s*(?=(?:SUMMARY|OBJECTIVE|EDUCATION|EXPERIENCE|WORK EXPERIENCE|PROJECTS|KEY PROJECTS|TECHNICAL SKILLS|SKILLS|CERTIFICATIONS|LEADERSHIP|EXTRACURRICULAR)\b)'
        splits = re.split(headers_pattern, text, flags=re.IGNORECASE)

        sections = {}
        for block in splits:
            block_str = block.strip()
            if not block_str:
                continue
            first_line = block_str.splitlines()[0].upper()
            content = "\n".join(block_str.splitlines()[1:])

            if any(k in first_line for k in ["SUMMARY", "OBJECTIVE", "PROFILE"]):
                sections["summary"] = content
            elif any(k in first_line for k in ["EDUCATION", "ACADEMIC"]):
                sections["education"] = content
            elif any(k in first_line for k in ["EXPERIENCE", "WORK", "EMPLOYMENT"]):
                sections["experience"] = content
            elif any(k in first_line for k in ["PROJECT", "PROJECTS"]):
                sections["projects"] = content
            elif any(k in first_line for k in ["SKILL", "TECHNOLOGY", "TECHNOLOGIES"]):
                sections["skills"] = content
            elif any(k in first_line for k in ["CERTIFICATION", "CERTIFICATE", "ACHIEVEMENT"]):
                sections["certifications"] = content
            elif any(k in first_line for k in ["LEADERSHIP", "EXTRACURRICULAR", "VOLUNTEER"]):
                sections["leadership"] = content

        return sections

    @staticmethod
    def _parse_education(text):
        if not text.strip():
            return []
        entries = []
        blocks = [b.strip() for b in text.split("\n\n") if b.strip()]
        if not blocks:
            blocks = [text.strip()]

        for block in blocks:
            lines = [l.strip() for l in block.splitlines() if l.strip()]
            inst = lines[0] if lines else "University / College"
            deg = lines[1] if len(lines) > 1 else "Bachelor of Technology"
            dates = ""
            gpa = ""

            for l in lines:
                if re.search(r'\b(20\d\d|19\d\d)\b', l):
                    dates = l
                if re.search(r'gpa|cgpa|score|%', l, re.IGNORECASE):
                    gpa = l

            entries.append({
                "institution": inst,
                "degree": deg,
                "location": "",
                "dates": dates,
                "gpa": gpa
            })

        return entries[:3]

    @staticmethod
    def _parse_coursework(text):
        courses = []
        keywords = [
            "Data Structures", "Algorithms", "Database Management", "Operating Systems",
            "Computer Networks", "Software Engineering", "Object-Oriented Programming",
            "Machine Learning", "Web Development", "Artificial Intelligence", "System Design"
        ]
        text_lower = text.lower()
        for kw in keywords:
            if kw.lower() in text_lower:
                courses.append(kw)
        return courses

    @staticmethod
    def _parse_experience(text):
        if not text.strip():
            return []
        items = []
        blocks = [b.strip() for b in re.split(r'\n(?=[A-Z0-9])', text) if b.strip()]
        for block in blocks[:4]:
            lines = [l.strip() for l in block.splitlines() if l.strip()]
            if not lines:
                continue
            title_comp = lines[0]
            bullets = []
            dates = ""
            for l in lines[1:]:
                if re.search(r'\b(20\d\d|19\d\d)\b', l):
                    dates = l
                elif l.startswith(('•', '-', '*', '1.', '2.', '3.')) or len(l) > 20:
                    clean_b = re.sub(r'^[•\-\*\d\.\s]+', '', l).strip()
                    if clean_b:
                        bullets.append(clean_b)

            items.append({
                "company": title_comp,
                "title": "Software Engineer Intern / Developer",
                "location": "",
                "dates": dates,
                "bullets": bullets if bullets else [title_comp]
            })
        return items

    @staticmethod
    def _parse_projects(text):
        if not text.strip():
            return []
        items = []
        blocks = [b.strip() for b in text.split("\n\n") if b.strip()]
        if not blocks:
            blocks = [text.strip()]

        for block in blocks[:4]:
            lines = [l.strip() for l in block.splitlines() if l.strip()]
            if not lines:
                continue
            name = lines[0]
            bullets = []
            tech = ""
            dates = ""

            for l in lines[1:]:
                if "tech" in l.lower() or "using" in l.lower() or "|" in l:
                    tech = l
                elif re.search(r'\b(20\d\d|19\d\d)\b', l):
                    dates = l
                else:
                    clean_b = re.sub(r'^[•\-\*\d\.\s]+', '', l).strip()
                    if clean_b:
                        bullets.append(clean_b)

            items.append({
                "name": name,
                "tech": tech,
                "dates": dates,
                "bullets": bullets if bullets else [name]
            })
        return items

    @staticmethod
    def _categorize_skills(text):
        extracted = SkillExtractor.extract_all_skills(text)
        tech_skills = extracted.get("technical_skills", [])

        languages = []
        tools = []
        frameworks = []
        libraries = []
        databases = []
        cloud = []
        other = []

        lang_keys = {'python', 'javascript', 'typescript', 'java', 'c++', 'c#', 'php', 'html', 'css', 'sql', 'r', 'go', 'rust', 'kotlin', 'swift'}
        db_keys = {'mysql', 'postgresql', 'mongodb', 'sqlite', 'redis', 'oracle', 'sql server'}
        fw_keys = {'react', 'angular', 'vue.js', 'next.js', 'node.js', 'express.js', 'django', 'flask', 'fastapi', 'spring boot', 'laravel', 'bootstrap', 'tailwind css'}
        lib_keys = {'scikit-learn', 'numpy', 'pandas', 'tensorflow', 'pytorch', 'opencv', 'matplotlib', 'seaborn', 'langchain'}
        cloud_keys = {'aws', 'azure', 'gcp', 'docker', 'kubernetes', 'vercel', 'firebase'}
        tool_keys = {'git', 'github', 'postman', 'vscode', 'jira', 'linux'}

        for skill in tech_skills:
            s_lower = skill.lower()
            if s_lower in lang_keys:
                languages.append(skill)
            elif s_lower in db_keys:
                databases.append(skill)
            elif s_lower in fw_keys:
                frameworks.append(skill)
            elif s_lower in lib_keys:
                libraries.append(skill)
            elif s_lower in cloud_keys:
                cloud.append(skill)
            elif s_lower in tool_keys:
                tools.append(skill)
            else:
                other.append(skill)

        return {
            "languages": languages,
            "developer_tools": tools,
            "frameworks": frameworks,
            "libraries": libraries,
            "databases": databases,
            "cloud": cloud,
            "other": other
        }

    @staticmethod
    def _parse_leadership(text):
        if not text.strip():
            return []
        lines = [l.strip() for l in text.splitlines() if l.strip()]
        if not lines:
            return []
        return [{
            "organization": lines[0],
            "role": "Coordinator / Member",
            "dates": "",
            "bullets": [lines[0]]
        }]

    @staticmethod
    def _parse_certifications(text):
        if not text.strip():
            return []
        certs = []
        lines = [l.strip() for l in text.splitlines() if l.strip()]
        for l in lines:
            clean_l = re.sub(r'^[•\-\*\d\.\s]+', '', l).strip()
            if clean_l and len(clean_l) > 3:
                certs.append(clean_l)
        return certs[:5]
