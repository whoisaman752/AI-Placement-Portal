import re

class JakeLatexGenerator:
    """Generates clean ATS-friendly LaTeX using Jake's Resume template."""

    @staticmethod
    def escape_latex(text):
        if not text:
            return ""
        if not isinstance(text, str):
            text = str(text)

        # Character replacements for LaTeX safety
        replacements = [
            ('\\', r'\textbackslash{}'),
            ('&', r'\&'),
            ('%', r'\%'),
            ('$', r'\$'),
            ('#', r'\#'),
            ('_', r'\_'),
            ('{', r'\{'),
            ('}', r'\}'),
            ('~', r'\textasciitilde{}'),
            ('^', r'\textasciicircum{}'),
        ]
        for old, new in replacements:
            text = text.replace(old, new)
        return text

    @staticmethod
    def generate_latex(structured_resume):
        esc = JakeLatexGenerator.escape_latex

        p = structured_resume.get("personal", {})
        name = esc(p.get("name", "Candidate"))
        email = esc(p.get("email", ""))
        phone = esc(p.get("phone", ""))
        linkedin = esc(p.get("linkedin", ""))
        github = esc(p.get("github", ""))
        portfolio = esc(p.get("portfolio", ""))

        # Header contact line building
        contacts = []
        if phone: contacts.append(phone)
        if email: contacts.append(f"\\href{{mailto:{email}}}{{{email}}}")
        if linkedin: contacts.append(f"\\href{{https://{linkedin}}}{{{linkedin}}}")
        if github: contacts.append(f"\\href{{https://{github}}}{{{github}}}")
        if portfolio: contacts.append(f"\\href{{{portfolio}}}{{{portfolio}}}")
        contact_line = " $|$ ".join(contacts)

        latex_parts = [
r"""\documentclass[letterpaper,11pt]{article}

\usepackage{latexsym}
\usepackage[empty]{fullpage}
\usepackage{titlesec}
\usepackage{marvosym}
\usepackage[usenames,dvipsnames]{color}
\usepackage{verbatim}
\usepackage{enumitem}
\usepackage[hidelinks]{hyperref}
\usepackage{fancyhdr}
\usepackage[english]{babel}
\usepackage{tabularx}
\pdfgentounicode=1

\pagestyle{fancy}
\fancyhf{}
\fancyfoot{}
\renewcommand{\headrulewidth}{0pt}
\renewcommand{\footrulewidth}{0pt}

\addtolength{\oddsidemargin}{-0.5in}
\addtolength{\evensidemargin}{-0.5in}
\addtolength{\textwidth}{1.0in}
\addtolength{\topmargin}{-.5in}
\addtolength{\textheight}{1.0in}

\urlstyle{same}

\raggedbottom
\raggedright
\setlength{\tabcolsep}{0in}

\titleformat{\section}{
  \vspace{-4pt}\scshape\raggedright\large
}{}{0em}{}[\color{black}\titlerule \vspace{-5pt}]

\newcommand{\resumeItem}[1]{
  \item\small{
    {#1 \vspace{-2pt}}
  }
}

\newcommand{\resumeSubheading}[4]{
  \vspace{-1pt}\item
    \begin{tabularx}{\textwidth}[t]{X r}
      \textbf{#1} & #2 \\
      \textit{\small#3} & \textit{\small #4} \\
    \end{tabularx}\vspace{-5pt}
}

\newcommand{\resumeProjectHeading}[2]{
    \vspace{-1pt}\item
    \begin{tabularx}{\textwidth}[t]{X r}
      \textbf{#1} & #2 \\
    \end{tabularx}\vspace{-5pt}
}

\renewcommand\labelitemii{$\vcenter{\hbox{\tiny$\bullet$}}$}

\newcommand{\resumeSubHeadingListStart}{\begin{itemize}[leftmargin=0.15in, label={}]}
\newcommand{\resumeSubHeadingListEnd}{\end{itemize}}
\newcommand{\resumeItemListStart}{\begin{itemize}}
\newcommand{\resumeItemListEnd}{\end{itemize}\vspace{-5pt}}

\begin{document}

%----------HEADING----------
\begin{center}
    \textbf{\Huge \scshape """ + name + r"""} \\ \vspace{1pt}
    \small """ + contact_line + r"""
\end{center}
"""
        ]

        # 1. Summary
        summary = esc(structured_resume.get("summary", ""))
        if summary:
            latex_parts.append(
r"""
%-----------SUMMARY-----------
\section{Professional Summary}
\small{""" + summary + r"""}
"""
            )

        # 2. Education
        education = structured_resume.get("education", [])
        if education:
            edu_items = []
            for edu in education:
                inst = esc(edu.get("institution", ""))
                deg = esc(edu.get("degree", ""))
                loc = esc(edu.get("location", ""))
                dates = esc(edu.get("dates", ""))
                gpa = esc(edu.get("gpa", ""))
                sub = f"{deg} -- GPA: {gpa}" if gpa else deg
                edu_items.append(f"\\resumeSubheading{{{inst}}}{{{dates}}}{{{sub}}}{{{loc}}}")

            latex_parts.append(
r"""
%-----------EDUCATION-----------
\section{Education}
  \resumeSubHeadingListStart
    """ + "\n    ".join(edu_items) + r"""
  \resumeSubHeadingListEnd
"""
            )

        # 2b. Relevant Coursework (inline, after Education)
        coursework = structured_resume.get("coursework", [])
        if coursework:
            cw_str = esc(", ".join(coursework))
            latex_parts.append(
r"""
%-----------COURSEWORK-----------
\section{Relevant Coursework}
 \begin{itemize}[leftmargin=0.15in, label={}]
    \small{\item{""" + cw_str + r"""}}
 \end{itemize}
"""
            )

        # 3. Experience
        experience = structured_resume.get("experience", [])
        if experience:
            exp_blocks = []
            for exp in experience:
                comp = esc(exp.get("company", ""))
                title = esc(exp.get("title", ""))
                loc = esc(exp.get("location", ""))
                dates = esc(exp.get("dates", ""))
                bullets = exp.get("bullets", [])

                b_items = "\n        ".join([f"\\resumeItem{{{esc(b)}}}" for b in bullets if b.strip()])
                exp_blocks.append(
f"""\\resumeSubheading{{{comp}}}{{{dates}}}{{{title}}}{{{loc}}}
      \\resumeItemListStart
        {b_items}
      \\resumeItemListEnd"""
                )

            latex_parts.append(
r"""
%-----------EXPERIENCE-----------
\section{Experience}
  \resumeSubHeadingListStart
    """ + "\n    ".join(exp_blocks) + r"""
  \resumeSubHeadingListEnd
"""
            )

        # 4. Projects
        projects = structured_resume.get("projects", [])
        if projects:
            proj_blocks = []
            for proj in projects:
                p_name = esc(proj.get("name", ""))
                tech = esc(proj.get("tech", ""))
                dates = esc(proj.get("dates", ""))
                bullets = proj.get("bullets", [])

                head_title = f"\\textbf{{{p_name}}} $|$ \\emph{{{tech}}}" if tech else f"\\textbf{{{p_name}}}"
                b_items = "\n        ".join([f"\\resumeItem{{{esc(b)}}}" for b in bullets if b.strip()])
                proj_blocks.append(
f"""\\resumeProjectHeading{{{head_title}}}{{{dates}}}
      \\resumeItemListStart
        {b_items}
      \\resumeItemListEnd"""
                )

            latex_parts.append(
r"""
%-----------PROJECTS-----------
\section{Projects}
  \resumeSubHeadingListStart
    """ + "\n    ".join(proj_blocks) + r"""
  \resumeSubHeadingListEnd
"""
            )

        # 5. Technical Skills
        skills = structured_resume.get("skills", {})
        skill_rows = []
        if skills.get("languages"):
            skill_rows.append(f"\\textbf{{Languages}}{{: {esc(', '.join(skills['languages']))}}}")
        if skills.get("frameworks"):
            skill_rows.append(f"\\textbf{{Frameworks/Libraries}}{{: {esc(', '.join(skills['frameworks'] + skills.get('libraries', [])))}}}")
        if skills.get("developer_tools") or skills.get("cloud"):
            skill_rows.append(f"\\textbf{{Developer Tools/Cloud}}{{: {esc(', '.join(skills.get('developer_tools', []) + skills.get('cloud', [])))}}}")
        if skills.get("databases"):
            skill_rows.append(f"\\textbf{{Databases}}{{: {esc(', '.join(skills['databases']))}}}")
        if skills.get("other"):
            skill_rows.append(f"\\textbf{{Other Skills}}{{: {esc(', '.join(skills['other']))}}}")

        if skill_rows:
            b_skills = "\n    ".join([f"\\item {row}" for row in skill_rows])
            latex_parts.append(
r"""
%-----------TECHNICAL SKILLS-----------
\section{Technical Skills}
 \begin{itemize}[leftmargin=0.15in, label={}]
    \small{
    """ + b_skills + r"""
    }
 \end{itemize}
"""
            )

        # 6. Leadership / Extracurricular
        leadership = structured_resume.get("leadership", [])
        if leadership:
            lead_blocks = []
            for lead in leadership:
                org = esc(lead.get("organization", ""))
                role = esc(lead.get("role", ""))
                dates = esc(lead.get("dates", ""))
                bullets = lead.get("bullets", [])
                b_items = "\n        ".join([f"\\resumeItem{{{esc(b)}}}" for b in bullets if b.strip()])
                lead_blocks.append(
f"""\\resumeSubheading{{{org}}}{{{dates}}}{{{role}}}{{}}
      \\resumeItemListStart
        {b_items}
      \\resumeItemListEnd"""
                )

            latex_parts.append(
r"""
%-----------LEADERSHIP-----------
\section{Leadership / Extracurricular}
  \resumeSubHeadingListStart
    """ + "\n    ".join(lead_blocks) + r"""
  \resumeSubHeadingListEnd
"""
            )

        # 7. Certifications
        certs = structured_resume.get("certifications", [])
        if certs:
            cert_items = "\n    ".join([f"\\item \\small{{{esc(c)}}}" for c in certs if c.strip()])
            latex_parts.append(
r"""
%-----------CERTIFICATIONS-----------
\section{Certifications}
 \begin{itemize}[leftmargin=0.15in]
    """ + cert_items + r"""
 \end{itemize}
"""
            )

        latex_parts.append("\n\\end{document}\n")
        return "".join(latex_parts)
