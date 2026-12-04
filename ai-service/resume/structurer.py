import re
from resume.skill_extractor import SkillExtractor

class ResumeStructurer:
    """Parses raw text into a structured JSON resume model."""

    SECTION_HEADERS = [
        "PROFESSIONAL SUMMARY", "ACADEMIC BACKGROUND", "WORK EXPERIENCE",
        "PERSONAL PROJECTS", "KEY PROJECTS", "TECHNICAL SKILLS",
        "RELEVANT COURSEWORK", "SUMMARY", "OBJECTIVE", "PROFILE",
        "EDUCATION", "EXPERIENCE", "EMPLOYMENT", "PROJECTS",
        "SKILLS", "TECHNOLOGIES", "CERTIFICATIONS", "CERTIFICATES",
        "ACHIEVEMENTS", "LEADERSHIP", "EXTRACURRICULAR", "VOLUNTEER",
        "COURSEWORK"
    ]

    @staticmethod
    def structure_resume(raw_text):
        if not raw_text:
            raw_text = ""

        raw_text = ResumeStructurer._normalize_text(raw_text)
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
    def _normalize_text(text):
        """Insert structural newlines for inline / flattened resume exports."""
        text = text.replace("\r\n", "\n").replace("\r", "\n")
        text = text.replace("&amp;", "&").replace("\u2013", "-").replace("\u2014", "-")
        text = re.sub(r'=+\s*', '\n', text)
        text = re.sub(r'(?<!\n)(•|\u2022)\s*', r'\n\1 ', text)

        headers_sorted = sorted(ResumeStructurer.SECTION_HEADERS, key=len, reverse=True)
        for header in headers_sorted:
            # Match whole-line header case-insensitively
            text = re.sub(
                rf'(?m)^[ \t]*({re.escape(header)})[ \t]*(?::|\n|\r|$)',
                r'\n\1\n',
                text,
                flags=re.IGNORECASE
            )

        # Match exact uppercase header in flattened text
        for header in headers_sorted:
            text = re.sub(
                rf'(?<!\n)\b({re.escape(header)})\b',
                r'\n\1\n',
                text
            )

        # Split inline job headers: "Title | Company" or "Title at Company"
        text = re.sub(
            r'(?<!\n)((?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\s+\d{4}\s*[–\-]\s*(?:Present|\d{4}))',
            r'\n\1',
            text,
            flags=re.IGNORECASE
        )

        text = re.sub(r'\n{3,}', '\n\n', text)
        return text.strip()

    @staticmethod
    def _extract_personal_info(text):
        lines = [line.strip() for line in text.splitlines() if line.strip()]
        name = lines[0] if lines else "Candidate"
        if re.search(r'resume|curriculum|cv|page|profile', name, re.IGNORECASE) and len(lines) > 1:
            name = lines[1]

        # Try to extract name from first line when contact details are inline
        if len(name) > 60 or '@' in name or 'http' in name or '|' in name:
            name_match = re.match(r'^([A-Z][a-zA-Z]+(?:\s+[A-Z][a-zA-Z]+){1,3})', lines[0] if lines else "")
            if name_match:
                name = name_match.group(1).strip()
            elif re.search(r'\d', name):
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
        headers_pattern = r'\n\s*(?=(?:SUMMARY|OBJECTIVE|PROFILE|EDUCATION|ACADEMIC BACKGROUND|EXPERIENCE|WORK EXPERIENCE|EMPLOYMENT|PROJECTS|KEY PROJECTS|PERSONAL PROJECTS|TECHNICAL SKILLS|SKILLS|TECHNOLOGIES|CERTIFICATIONS|LEADERSHIP|EXTRACURRICULAR|VOLUNTEER|COURSEWORK)\b)'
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
    def _is_section_header_token(s):
        if not s:
            return False
        cleaned = re.sub(r'^[•\-\*–→◦\d\.\)\s]+', '', s).strip().strip(':').upper()
        header_tokens = {
            'TECHNICAL', 'SKILLS', 'TECHNICAL SKILLS', 'EXPERIENCE', 'WORK EXPERIENCE',
            'PROJECTS', 'KEY PROJECTS', 'EDUCATION', 'ACADEMIC BACKGROUND', 'SUMMARY',
            'OBJECTIVE', 'PROFILE', 'CERTIFICATIONS', 'ACHIEVEMENTS', 'LEADERSHIP',
            'EXTRACURRICULAR', 'COURSEWORK', 'TECHNOLOGIES', 'TOOLS', 'LANGUAGES',
            'DATABASES', 'FRAMEWORKS'
        }
        return cleaned in header_tokens

    @staticmethod
    def _parse_education(text):
        if not text.strip():
            return []
        entries = []
        blocks = [b.strip() for b in text.split("\n\n") if b.strip()]
        if not blocks:
            blocks = [text.strip()]

        for block in blocks:
            raw_lines = [l.strip() for l in block.splitlines() if l.strip()]
            if not raw_lines:
                continue

            # If lines contain comma-delimited single lines with degree/dates/institution, split them
            lines = []
            for rl in raw_lines:
                if (',' in rl or '|' in rl) and re.search(r'\b(20\d\d|19\d\d|Graduated|Present)\b', rl):
                    subparts = [p.strip() for p in re.split(r'\s*[,|]\s*', rl) if p.strip()]
                    lines.extend(subparts)
                else:
                    lines.append(rl)

            inst  = ""
            deg   = ""
            dates = ""
            gpa   = ""
            location = ""

            for l in lines:
                # Date range / graduation detection
                if re.search(r'\b(20\d\d|19\d\d|Graduated|Present)\b', l, re.IGNORECASE) and not dates:
                    dates = l.strip()
                    continue

                # GPA / CGPA / Score
                if re.search(r'\b(gpa|cgpa|score|grade)\b', l, re.IGNORECASE) or re.search(r'\d+\.\d+\s*/\s*\d+', l):
                    gpa = l.strip()
                    continue

                # Degree line (contains Bachelor, Master, B.Tech, B.S., B.E., M.Tech, M.S., Ph.D., Diploma, etc.)
                if not deg and re.search(r'\b(bachelor|master|b\.?tech|b\.?e\.?|m\.?tech|bsc|msc|phd|diploma|b\.?sc|m\.?sc|b\.?com|mba|b\.?s\.?|m\.?s\.?)\b', l, re.IGNORECASE):
                    deg = l.strip()
                    continue

                # Institution line (contains University, College, Institute, School, Academy)
                if not inst and re.search(r'\b(university|college|institute|school|academy)\b', l, re.IGNORECASE):
                    inst = l.strip()
                    continue

                if not location and re.search(r'\b(mumbai|pune|delhi|bangalore|hyderabad|chennai|california|new york|india|usa|uk)\b', l, re.IGNORECASE):
                    location = l.strip()
                    continue

                if not inst:
                    inst = l.strip()
                elif not deg and inst.lower() != l.strip().lower():
                    deg = l.strip()

            if not deg and not inst:
                continue

            if not deg:
                deg = "Bachelor of Technology"
            if not inst:
                inst = "University"

            # Avoid duplicates if inst == deg
            if inst.lower() == deg.lower():
                deg = "Bachelor of Technology"

            entries.append({
                "institution": inst,
                "degree":      deg,
                "location":    location,
                "dates":       dates,
                "gpa":         gpa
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
        """Parse experience section into structured job entries."""
        if not text.strip():
            return []

        items = []
        blocks = [b.strip() for b in re.split(r'\n{2,}', text) if b.strip()]
        if not blocks or len(blocks) == 1:
            blocks = ResumeStructurer._split_experience_blocks(text)

        for block in blocks[:6]:
            lines = [l.strip() for l in block.splitlines() if l.strip()]
            if not lines:
                continue

            company  = ""
            title    = ""
            dates    = ""
            location = ""
            bullets  = []

            first_line = lines[0]
            body_lines = lines[1:]

            # Support "Title | Company | Dates", "Title | Company", "Title at Company", "Company - Title"
            pipe_parts = [p.strip() for p in first_line.split('|') if p.strip()]
            if len(pipe_parts) == 3:
                p1, p2, p3 = pipe_parts
                role_regex = r'(intern|engineer|developer|analyst|manager|lead|associate|consultant|scientist|designer|architect)'
                if re.search(role_regex, p1, re.IGNORECASE):
                    title, company, dates = p1, p2, p3
                elif re.search(role_regex, p2, re.IGNORECASE):
                    company, title, dates = p1, p2, p3
                else:
                    title, company, dates = p1, p2, p3
            elif len(pipe_parts) == 2:
                p1, p2 = pipe_parts
                role_regex = r'(intern|engineer|developer|analyst|manager|lead|associate|consultant|scientist|designer|architect)'
                if re.search(role_regex, p1, re.IGNORECASE):
                    title, company = p1, p2
                elif re.search(role_regex, p2, re.IGNORECASE):
                    title, company = p2, p1
                else:
                    title, company = p1, p2
            elif ' at ' in first_line.lower() or ' - ' in first_line or ' – ' in first_line:
                parts = re.split(r'\s+at\s+|\s+[\-–]\s+', first_line, maxsplit=1, flags=re.IGNORECASE)
                if len(parts) == 2:
                    p1, p2 = parts[0].strip(), parts[1].strip()
                    role_regex = r'(intern|engineer|developer|analyst|manager|lead|associate|consultant|scientist|designer|architect)'
                    if re.search(role_regex, p1, re.IGNORECASE):
                        title, company = p1, p2
                    elif re.search(role_regex, p2, re.IGNORECASE):
                        title, company = p2, p1
                    else:
                        title, company = p1, p2
            else:
                company = first_line

            # Filter out stray header tokens
            if ResumeStructurer._is_section_header_token(company) or ResumeStructurer._is_section_header_token(title):
                continue

            for l in body_lines:
                # Date line detection
                if re.search(r'\b(20\d\d|19\d\d|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\b', l):
                    if not dates:
                        dates = l.strip()
                    continue

                # Bullet points
                if l.startswith(('•', '-', '*', '–', '→', '◦')) or re.match(r'^\d+[.)\s]', l):
                    clean_b = re.sub(r'^[•\-\*–→◦\d\.\)\s]+', '', l).strip()
                    if clean_b and not ResumeStructurer._is_section_header_token(clean_b):
                        bullets.append(clean_b)
                    continue

                # Title detection if not set yet
                if not title and len(l) < 80 and not l.startswith('http'):
                    if re.search(r'(intern|engineer|developer|analyst|manager|lead|associate|consultant|scientist|designer|architect)', l, re.IGNORECASE):
                        title = l.strip()
                        continue

                # Otherwise treat as bullet point if descriptive
                if len(l) > 15:
                    clean_b = re.sub(r'^[•\-\*–→◦\d\.\)\s]+', '', l).strip()
                    if clean_b and not ResumeStructurer._is_section_header_token(clean_b):
                        bullets.append(clean_b)

            if not title:
                title = "Software Developer"
            if not company:
                company = "Company"

            items.append({
                "company":  company,
                "title":    title,
                "location": location,
                "dates":    dates,
                "bullets":  bullets
            })

        return items[:6]

    @staticmethod
    def _split_experience_blocks(text):
        """Split experience text into blocks where each block = one job entry."""
        lines = text.splitlines()
        blocks = []
        current_block = []

        for line in lines:
            stripped = line.strip()
            if not stripped:
                if current_block:
                    blocks.append('\n'.join(current_block))
                    current_block = []
                continue

            # Detect a likely new job header
            is_header = (
                len(stripped) < 100
                and not stripped.startswith(('•', '-', '*', '–', '→', '◦'))
                and not re.match(r'^\d+[.)\s]', stripped)
                and not re.search(r'\b(20\d\d|19\d\d|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\b', stripped)
                and not re.search(r'^(worked|built|developed|created|designed|implemented|managed|led)', stripped, re.IGNORECASE)
            )

            if is_header and current_block and len(current_block) > 1:
                blocks.append('\n'.join(current_block))
                current_block = [stripped]
            else:
                current_block.append(stripped)

        if current_block:
            blocks.append('\n'.join(current_block))

        return [b for b in blocks if b.strip()]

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

            first_line = lines[0]
            name = first_line
            tech = ""
            dates = ""
            bullets = []

            # Extract name vs tech vs dates: "Project Name | Tech Stack | Dates" or "Project Name | Tech Stack"
            pipe_parts = [p.strip() for p in first_line.split('|') if p.strip()]
            if len(pipe_parts) == 3:
                name, tech, dates = pipe_parts
            elif len(pipe_parts) == 2:
                name, tech = pipe_parts
            elif ' - ' in first_line or ' – ' in first_line:
                parts = re.split(r'\s+[\-–]\s+', first_line, maxsplit=1)
                if len(parts) == 2:
                    name, tech = parts[0].strip(), parts[1].strip()

            # Filter out stray header tokens
            if ResumeStructurer._is_section_header_token(name):
                continue

            for l in lines[1:]:
                # Only explicit tech headers
                if re.match(r'^(tech|technologies|tech stack|tools|built with)[:\s]', l, re.IGNORECASE):
                    tech = re.sub(r'^(tech|technologies|tech stack|tools|built with)[:\s]*', '', l, flags=re.IGNORECASE).strip()
                elif re.search(r'\b(20\d\d|19\d\d)\b', l) and len(l) < 30 and not l.startswith(('•', '-', '*')):
                    dates = l
                else:
                    clean_b = re.sub(r'^[•\-\*–→◦\d\.\)\s]+', '', l).strip()
                    if clean_b and not ResumeStructurer._is_section_header_token(clean_b):
                        bullets.append(clean_b)

            valid_bullets = [b for b in bullets if not ResumeStructurer._is_section_header_token(b)]
            items.append({
                "name": name,
                "tech": tech,
                "dates": dates,
                "bullets": valid_bullets if valid_bullets else [name]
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

