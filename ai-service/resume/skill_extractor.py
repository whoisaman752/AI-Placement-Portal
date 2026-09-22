import re
from collections import OrderedDict

class SkillExtractor:
    """Extracts technical skills, important phrases, and soft skills from text.

    Design principles:
    - Longest-match-first: multi-word skills are matched before their sub-words.
    - Alias normalisation: react.js → React, node → Node.js, etc.
    - Generic JD prose never appears in skill lists.
    - Five output categories: matched/missing technical skills,
      matched/missing important phrases, matched/missing soft skills.
    """

    # ------------------------------------------------------------------ #
    #  TECHNICAL SKILL DATABASE (canonical display names, lowercase keys)  #
    # ------------------------------------------------------------------ #
    # Values are canonical display strings; keys are canonical lower forms.
    # Longer entries must be added – alias resolution happens separately.
    TECHNICAL_SKILLS: dict[str, str] = {
        # Programming Languages
        "python": "Python",
        "javascript": "JavaScript",
        "typescript": "TypeScript",
        "java": "Java",
        "c++": "C++",
        "c#": "C#",
        "c": "C",
        "go": "Go",
        "golang": "Go",
        "rust": "Rust",
        "php": "PHP",
        "ruby": "Ruby",
        "swift": "Swift",
        "kotlin": "Kotlin",
        "scala": "Scala",
        "r": "R",
        "dart": "Dart",
        "matlab": "MATLAB",
        "perl": "Perl",
        "html": "HTML",
        "html5": "HTML5",
        "css": "CSS",
        "css3": "CSS3",
        "sql": "SQL",
        "bash": "Bash",
        "shell scripting": "Shell Scripting",
        "powershell": "PowerShell",

        # Frontend Frameworks & Libraries
        "react": "React",
        "react.js": "React",
        "angular": "Angular",
        "vue": "Vue.js",
        "vue.js": "Vue.js",
        "next.js": "Next.js",
        "nuxt.js": "Nuxt.js",
        "svelte": "Svelte",
        "bootstrap": "Bootstrap",
        "tailwind css": "Tailwind CSS",
        "tailwindcss": "Tailwind CSS",
        "tailwind": "Tailwind CSS",
        "jquery": "jQuery",
        "sass": "Sass",
        "less": "Less",
        "webpack": "Webpack",
        "vite": "Vite",
        "redux": "Redux",
        "zustand": "Zustand",

        # Backend Frameworks & APIs
        "node.js": "Node.js",
        "express.js": "Express.js",
        "express": "Express.js",
        "django": "Django",
        "flask": "Flask",
        "fastapi": "FastAPI",
        "spring boot": "Spring Boot",
        "spring": "Spring",
        "laravel": "Laravel",
        "asp.net": "ASP.NET",
        ".net": ".NET",
        "ruby on rails": "Ruby on Rails",
        "graphql": "GraphQL",
        "rest api": "REST API",
        "restful api": "REST API",
        "restful apis": "REST API",
        "soap": "SOAP",
        "grpc": "gRPC",
        "microservices": "Microservices",
        "websockets": "WebSockets",
        "websocket": "WebSockets",

        # Databases & Caching
        "mysql": "MySQL",
        "mariadb": "MariaDB",
        "postgresql": "PostgreSQL",
        "postgres": "PostgreSQL",
        "mongodb": "MongoDB",
        "sqlite": "SQLite",
        "redis": "Redis",
        "elasticsearch": "Elasticsearch",
        "cassandra": "Cassandra",
        "oracle": "Oracle DB",
        "sql server": "SQL Server",
        "dynamodb": "DynamoDB",
        "firebase": "Firebase",
        "firestore": "Firestore",
        "neo4j": "Neo4j",
        "supabase": "Supabase",
        "pinecone": "Pinecone",
        "chromadb": "ChromaDB",
        "weaviate": "Weaviate",

        # DevOps, Cloud & Infrastructure
        "docker": "Docker",
        "kubernetes": "Kubernetes",
        "k8s": "Kubernetes",
        "aws": "AWS",
        "amazon web services": "AWS",
        "azure": "Azure",
        "gcp": "GCP",
        "google cloud": "GCP",
        "terraform": "Terraform",
        "ansible": "Ansible",
        "jenkins": "Jenkins",
        "github actions": "GitHub Actions",
        "gitlab ci": "GitLab CI",
        "ci/cd": "CI/CD",
        "nginx": "Nginx",
        "apache": "Apache",
        "linux": "Linux",
        "unix": "Unix",
        "vercel": "Vercel",
        "netlify": "Netlify",
        "heroku": "Heroku",
        "cloud computing": "Cloud Computing",

        # AI / ML / Data Science
        "machine learning": "Machine Learning",
        "deep learning": "Deep Learning",
        "artificial intelligence": "Artificial Intelligence",
        "data science": "Data Science",
        "tensorflow": "TensorFlow",
        "pytorch": "PyTorch",
        "keras": "Keras",
        "scikit-learn": "Scikit-learn",
        "sklearn": "Scikit-learn",
        "pandas": "Pandas",
        "numpy": "NumPy",
        "scipy": "SciPy",
        "nlp": "NLP",
        "natural language processing": "Natural Language Processing",
        "computer vision": "Computer Vision",
        "opencv": "OpenCV",
        "llm": "LLM",
        "large language model": "LLM",
        "large language models": "LLM",
        "genai": "Generative AI",
        "generative ai": "Generative AI",
        "prompt engineering": "Prompt Engineering",
        "langchain": "LangChain",
        "llamaindex": "LlamaIndex",
        "llama": "LLaMA",
        "rag": "RAG",
        "retrieval-augmented generation": "Retrieval-Augmented Generation",
        "retrieval augmented generation": "Retrieval-Augmented Generation",
        "vector database": "Vector Database",
        "vector databases": "Vector Database",
        "embedding": "Embeddings",
        "embeddings": "Embeddings",
        "hugging face": "Hugging Face",
        "huggingface": "Hugging Face",
        "power bi": "Power BI",
        "tableau": "Tableau",
        "spark": "Apache Spark",
        "apache spark": "Apache Spark",
        "hadoop": "Hadoop",
        "data pipeline": "Data Pipeline",
        "data pipelines": "Data Pipeline",

        # Testing & QA
        "unit testing": "Unit Testing",
        "jest": "Jest",
        "pytest": "Pytest",
        "selenium": "Selenium",
        "cypress": "Cypress",
        "playwright": "Playwright",
        "junit": "JUnit",
        "postman": "Postman",

        # Version Control & Collaboration
        "git": "Git",
        "github": "GitHub",
        "gitlab": "GitLab",
        "bitbucket": "Bitbucket",
        "jira": "Jira",
        "confluence": "Confluence",

        # Architecture & Methodology
        "object oriented programming": "OOP",
        "oop": "OOP",
        "data structures": "Data Structures",
        "algorithms": "Algorithms",
        "data structures and algorithms": "Data Structures & Algorithms",
        "dsa": "Data Structures & Algorithms",
        "system design": "System Design",
        "design patterns": "Design Patterns",
        "api design": "API Design",
        "mvc": "MVC",
        "solid principles": "SOLID Principles",
    }

    # ------------------------------------------------------------------ #
    #  SKILL ALIASES (variant → canonical key in TECHNICAL_SKILLS)        #
    # ------------------------------------------------------------------ #
    # Maps raw text variants to canonical keys that exist in TECHNICAL_SKILLS.
    SKILL_ALIASES: dict[str, str] = {
        # JavaScript variants
        "js": "javascript",
        "ecmascript": "javascript",
        "es6": "javascript",
        "es2015": "javascript",

        # TypeScript variants
        "ts": "typescript",

        # React variants
        "reactjs": "react",
        "react js": "react",

        # Node.js variants
        "node": "node.js",
        "nodejs": "node.js",
        "node js": "node.js",

        # Next.js variants
        "nextjs": "next.js",
        "next js": "next.js",

        # Express variants
        "expressjs": "express",
        "express js": "express",

        # PostgreSQL variants
        "pgsql": "postgresql",
        "pg": "postgresql",

        # MongoDB variants
        "mongo": "mongodb",

        # REST API variants
        "rest": "rest api",
        "restful": "rest api",
        "rest apis": "rest api",
        "http api": "rest api",

        # Kubernetes variants
        "kube": "kubernetes",

        # AWS variants
        "amazon aws": "aws",
        "amazon s3": "aws",

        # TensorFlow variants
        "tf": "tensorflow",

        # PyTorch variants
        "torch": "pytorch",

        # Scikit-learn variants
        "scikit learn": "scikit-learn",

        # Machine Learning variants
        "ml": "machine learning",

        # RAG variants
        "rag pipeline": "retrieval-augmented generation",
        "rag pipelines": "retrieval-augmented generation",

        # LLaMA variants
        "llama2": "llama",
        "llama 2": "llama",
        "llama3": "llama",
        "llama 3": "llama",

        # C++ variants
        "cpp": "c++",

        # Tailwind variants
        "tailwind": "tailwind css",

        # Vue variants
        "vuejs": "vue.js",
        "vue js": "vue.js",

        # GitHub Actions
        "gh actions": "github actions",

        # CI/CD variants
        "cicd": "ci/cd",
        "continuous integration": "ci/cd",
        "continuous deployment": "ci/cd",
        "continuous delivery": "ci/cd",

        # NLP
        "natural language processing": "nlp",

        # DSA
        "data structure": "data structures",
    }

    # ------------------------------------------------------------------ #
    #  IMPORTANT PHRASES (multi-word domain/role phrases)                  #
    # ------------------------------------------------------------------ #
    # These are significant job/domain phrases that are NOT purely technical
    # skills but carry ATS weight. Stored as lowercase → display name.
    IMPORTANT_PHRASES: dict[str, str] = {
        # Role titles
        "full stack software engineer": "Full Stack Software Engineer",
        "full stack developer": "Full Stack Developer",
        "full-stack developer": "Full Stack Developer",
        "software engineer": "Software Engineer",
        "software developer": "Software Developer",
        "backend developer": "Backend Developer",
        "frontend developer": "Frontend Developer",
        "data engineer": "Data Engineer",
        "data scientist": "Data Scientist",
        "ml engineer": "ML Engineer",
        "devops engineer": "DevOps Engineer",
        "cloud architect": "Cloud Architect",
        "solutions architect": "Solutions Architect",

        # Methodology phrases
        "agile/scrum": "Agile/Scrum",
        "agile scrum": "Agile/Scrum",
        "agile methodology": "Agile Methodology",
        "scrum methodology": "Scrum Methodology",
        "test driven development": "Test-Driven Development",
        "test-driven development": "Test-Driven Development",
        "tdd": "TDD",
        "domain driven design": "Domain-Driven Design",
        "ddd": "DDD",

        # AI/ML process phrases
        "retrieval-augmented generation": "Retrieval-Augmented Generation",
        "retrieval augmented generation": "Retrieval-Augmented Generation",
        "rag pipelines": "RAG Pipelines",
        "rag pipeline": "RAG Pipeline",
        "model fine-tuning": "Model Fine-tuning",
        "model finetuning": "Model Fine-tuning",
        "model training": "Model Training",
        "inference pipeline": "Inference Pipeline",
        "llm integration": "LLM Integration",
        "ai-powered": "AI-Powered",

        # Process / Architecture phrases
        "scalable web applications": "Scalable Web Applications",
        "scalable applications": "Scalable Applications",
        "restful apis": "RESTful APIs",
        "restful api": "RESTful API",
        "api integration": "API Integration",
        "third-party api": "Third-Party API",
        "third party api": "Third-Party API",
        "web application": "Web Application",
        "web applications": "Web Applications",
        "single page application": "Single Page Application",
        "spa": "SPA",
        "progressive web app": "Progressive Web App",
        "pwa": "PWA",
        "server-side rendering": "Server-Side Rendering",
        "ssr": "SSR",
        "static site generation": "Static Site Generation",
        "ssg": "SSG",
        "microservices architecture": "Microservices Architecture",
        "event-driven architecture": "Event-Driven Architecture",
        "database design": "Database Design",
        "database optimization": "Database Optimization",
        "query optimization": "Query Optimization",
        "performance optimization": "Performance Optimization",
        "code review": "Code Review",
        "version control": "Version Control",
        "cross-functional team": "Cross-Functional Team",
        "cross functional team": "Cross-Functional Team",
        "open source": "Open Source",

        # Domain phrases worth preserving
        "natural language processing": "Natural Language Processing",
        "computer vision": "Computer Vision",
        "data pipeline": "Data Pipeline",
        "data pipelines": "Data Pipelines",
        "machine learning": "Machine Learning",
        "deep learning": "Deep Learning",
        "cloud infrastructure": "Cloud Infrastructure",
        "cloud deployment": "Cloud Deployment",
        "ci/cd pipeline": "CI/CD Pipeline",
        "ci/cd pipelines": "CI/CD Pipelines",
        "object-oriented programming": "Object-Oriented Programming",
        "object oriented programming": "Object-Oriented Programming",
    }

    # ------------------------------------------------------------------ #
    #  SOFT SKILLS                                                         #
    # ------------------------------------------------------------------ #
    SOFT_SKILLS: dict[str, str] = {
        "problem solving": "Problem-Solving",
        "problem-solving": "Problem-Solving",
        "communication": "Communication",
        "leadership": "Leadership",
        "teamwork": "Teamwork",
        "collaboration": "Collaboration",
        "critical thinking": "Critical Thinking",
        "time management": "Time Management",
        "adaptability": "Adaptability",
        "project management": "Project Management",
        "attention to detail": "Attention to Detail",
        "analytical thinking": "Analytical Thinking",
        "analytical skills": "Analytical Skills",
        "interpersonal skills": "Interpersonal Skills",
        "verbal communication": "Verbal Communication",
        "written communication": "Written Communication",
        "self-motivated": "Self-Motivated",
        "self motivated": "Self-Motivated",
        "fast learner": "Fast Learner",
        "quick learner": "Quick Learner",
        "multitasking": "Multitasking",
        "creativity": "Creativity",
        "initiative": "Initiative",
        "ownership": "Ownership",
        "accountability": "Accountability",
    }

    # ------------------------------------------------------------------ #
    #  PROSE STOPWORDS (words that are NOT ATS keywords despite passing   #
    #  general stopword filters)                                           #
    # ------------------------------------------------------------------ #
    PROSE_STOPWORDS: frozenset = frozenset({
        # Generic JD section headers
        "overview", "responsibilities", "qualifications", "requirements",
        "description", "summary", "objective", "introduction",
        "skills", "education", "experience", "background",
        # Generic verbs
        "seeking", "looking", "hiring", "build", "building", "built",
        "develop", "developing", "developed", "create", "creating", "maintain",
        "maintaining", "design", "designing", "implement", "implementing",
        "manage", "managing", "handle", "handling", "work", "working",
        "collaborate", "collaborating", "ensure", "ensuring",
        "provide", "providing", "support", "supporting",
        # Generic adjectives / nouns
        "modern", "latest", "current", "new", "good", "great", "strong",
        "excellent", "proficient", "familiar", "knowledge", "understanding",
        "ability", "capable", "experience", "experiences",
        "server", "client", "side", "stack", "layer",
        "application", "applications", "service", "services",
        "system", "systems", "platform", "platforms",
        "product", "products", "feature", "features",
        "solution", "solutions", "tool", "tools",
        "environment", "environments", "infrastructure",
        "performance", "quality", "efficiency",
        "team", "teams", "member", "members", "role", "roles",
        "position", "opportunity", "candidate", "candidates",
        "company", "organization", "startup", "industry",
        "project", "projects", "task", "tasks",
        "join", "joining", "welcome", "ideal",
        "including", "includes", "include",
        "required", "preferred", "plus", "bonus",
        "years", "year", "months", "month",
        "level", "levels", "junior", "senior", "lead", "principal",
    })

    # Pre-sorted lists for longest-match-first matching
    _sorted_technical_keys: list[str] = []
    _sorted_alias_keys: list[str] = []
    _sorted_phrase_keys: list[str] = []
    _sorted_soft_keys: list[str] = []
    _initialised: bool = False

    # ------------------------------------------------------------------ #
    #  Initialisation                                                       #
    # ------------------------------------------------------------------ #

    @classmethod
    def _ensure_init(cls):
        if cls._initialised:
            return
        # Sort all lookup keys longest-first to prefer multi-word matches
        cls._sorted_technical_keys = sorted(cls.TECHNICAL_SKILLS.keys(), key=len, reverse=True)
        cls._sorted_alias_keys = sorted(cls.SKILL_ALIASES.keys(), key=len, reverse=True)
        cls._sorted_phrase_keys = sorted(cls.IMPORTANT_PHRASES.keys(), key=len, reverse=True)
        cls._sorted_soft_keys = sorted(cls.SOFT_SKILLS.keys(), key=len, reverse=True)
        cls._initialised = True

    # ------------------------------------------------------------------ #
    #  Normalisation helpers                                                #
    # ------------------------------------------------------------------ #

    @classmethod
    def _normalize_input(cls, text: str) -> str:
        """Lowercase + collapse whitespace + protect special symbols."""
        text = text.lower()
        # Protect special tech symbols
        text = re.sub(r'c\+\+', 'c++', text)
        text = re.sub(r'\.net\b', '.net', text)
        text = re.sub(r'asp\.net', 'asp.net', text)
        # Collapse multiple spaces
        text = re.sub(r'\s+', ' ', text)
        return text.strip()

    @classmethod
    def _resolve_alias(cls, key: str) -> str:
        """Resolve alias to canonical technical skill key (or return as-is)."""
        # Check aliases table first
        if key in cls.SKILL_ALIASES:
            return cls.SKILL_ALIASES[key]
        return key

    @classmethod
    def _match_pattern(cls, term: str, text: str) -> bool:
        """True if term appears as a standalone token/phrase in text."""
        # Escape special regex chars in the term
        escaped = re.escape(term)
        # Word boundary: allow alphanumeric + special tech chars around term
        pattern = r'(?<![a-zA-Z0-9_#+])' + escaped + r'(?![a-zA-Z0-9_#+])'
        return bool(re.search(pattern, text, re.IGNORECASE))

    # ------------------------------------------------------------------ #
    #  Core extraction methods                                             #
    # ------------------------------------------------------------------ #

    @classmethod
    def extract_technical_skills(cls, text: str) -> dict[str, str]:
        """Return {canonical_key: display_name} for all technical skills found in text."""
        cls._ensure_init()
        normalised = cls._normalize_input(text)
        found: dict[str, str] = {}

        for raw_key in cls._sorted_technical_keys:
            display = cls.TECHNICAL_SKILLS[raw_key]
            # Skip if we've already matched this display name (deduplication)
            if display in found.values():
                continue
            if cls._match_pattern(raw_key, normalised):
                found[raw_key] = display

        # Also scan for alias variants
        for alias_key in cls._sorted_alias_keys:
            canonical_key = cls.SKILL_ALIASES[alias_key]
            if canonical_key not in cls.TECHNICAL_SKILLS:
                continue
            display = cls.TECHNICAL_SKILLS[canonical_key]
            if display in found.values():
                continue
            if cls._match_pattern(alias_key, normalised):
                found[canonical_key] = display

        return found

    @classmethod
    def extract_important_phrases(cls, text: str) -> dict[str, str]:
        """Return {canonical_key: display_name} for important phrases found in text."""
        cls._ensure_init()
        normalised = cls._normalize_input(text)
        found: dict[str, str] = {}

        for phrase_key in cls._sorted_phrase_keys:
            display = cls.IMPORTANT_PHRASES[phrase_key]
            if display in found.values():
                continue
            if cls._match_pattern(phrase_key, normalised):
                found[phrase_key] = display

        return found

    @classmethod
    def extract_soft_skills(cls, text: str) -> dict[str, str]:
        """Return {canonical_key: display_name} for soft skills found in text."""
        cls._ensure_init()
        normalised = cls._normalize_input(text)
        found: dict[str, str] = {}

        for soft_key in cls._sorted_soft_keys:
            display = cls.SOFT_SKILLS[soft_key]
            if display in found.values():
                continue
            if cls._match_pattern(soft_key, normalised):
                found[soft_key] = display

        return found

    # ------------------------------------------------------------------ #
    #  Comparison (5-category output)                                      #
    # ------------------------------------------------------------------ #

    @classmethod
    def compare_skills(cls, resume_text: str, jd_text: str) -> dict:
        """Compare resume against JD and return 5-category skill analysis.

        Returns:
            matched_technical_skills    – technical skills in BOTH resume and JD
            missing_technical_skills    – technical skills in JD but NOT in resume
            matched_important_phrases   – domain phrases in BOTH
            missing_important_phrases   – domain phrases in JD but NOT in resume
            matched_soft_skills         – soft skills in BOTH
            missing_soft_skills         – soft skills in JD but NOT in resume
            jd_skill_count              – total technical skills required by JD
            matched_count               – number of technical skill matches
            # Legacy flat lists (used by DB storage / PHP fallback)
            matched_skills              – combined matched (technical + phrases)
            missing_skills              – missing technical skills only
        """
        cls._ensure_init()

        # --- Technical skills ---
        resume_tech = cls.extract_technical_skills(resume_text)  # {key: display}
        jd_tech = cls.extract_technical_skills(jd_text)

        resume_tech_displays = set(resume_tech.values())
        jd_tech_displays = set(jd_tech.values())

        # Logical SQL coverage rule:
        # If resume has any RDBMS/SQL database, candidate has SQL coverage
        sql_databases = {'MySQL', 'PostgreSQL', 'SQLite', 'MariaDB', 'Oracle DB', 'SQL Server'}
        if (resume_tech_displays & sql_databases) and ('SQL' in jd_tech_displays):
            resume_tech_displays.add('SQL')

        matched_tech = sorted(jd_tech_displays & resume_tech_displays)
        missing_tech = sorted(jd_tech_displays - resume_tech_displays)

        # --- Important phrases ---
        resume_phrases = cls.extract_important_phrases(resume_text)
        jd_phrases = cls.extract_important_phrases(jd_text)

        resume_phrase_displays = set(resume_phrases.values())
        jd_phrase_displays = set(jd_phrases.values())

        matched_phrases = sorted(jd_phrase_displays & resume_phrase_displays)
        missing_phrases = sorted(jd_phrase_displays - resume_phrase_displays)

        # --- Soft skills ---
        resume_soft = cls.extract_soft_skills(resume_text)
        jd_soft = cls.extract_soft_skills(jd_text)

        resume_soft_displays = set(resume_soft.values())
        jd_soft_displays = set(jd_soft.values())

        matched_soft = sorted(jd_soft_displays & resume_soft_displays)
        missing_soft = sorted(jd_soft_displays - resume_soft_displays)

        # Filter job roles out of missing technical skills
        role_keywords = {'full stack developer', 'full stack engineer', 'software engineer', 'backend developer', 'frontend developer', 'data engineer', 'devops engineer'}
        clean_missing_tech = [s for s in missing_tech if s.lower() not in role_keywords]

        # --- Legacy flat lists for backward compat ---
        all_matched = sorted(set(matched_tech) | set(matched_phrases))
        all_missing = sorted(set(clean_missing_tech))

        return {
            # Five categories
            "matched_technical_skills": matched_tech,
            "missing_technical_skills": clean_missing_tech,
            "matched_important_phrases": matched_phrases,
            "missing_important_phrases": missing_phrases,
            "matched_soft_skills": matched_soft,
            "missing_soft_skills": missing_soft,
            # Scoring helpers
            "jd_skill_count": len(jd_tech_displays),
            "matched_count": len(matched_tech),
            # Legacy flat lists (DB / PHP compat)
            "matched_skills": all_matched,
            "missing_skills": all_missing,
            # Debug info
            "resume_skills": sorted(resume_tech_displays),
            "jd_skills": sorted(jd_tech_displays),
        }

    @classmethod
    def categorize_jd_gaps(cls, missing_tech: list, missing_phrases: list, raw_text: str) -> dict:
        """Categorizes missing items required by the JD into structured buckets for awareness."""
        cls._ensure_init()
        text_lower = (raw_text or "").lower()

        lang_set = {'Python', 'JavaScript', 'TypeScript', 'Java', 'C++', 'C#', 'PHP', 'HTML', 'HTML5', 'CSS', 'CSS3', 'SQL', 'R', 'Go', 'Rust', 'Swift', 'Kotlin', 'Dart', 'Ruby'}
        db_set = {'MySQL', 'PostgreSQL', 'MongoDB', 'SQLite', 'Redis', 'Elasticsearch', 'Cassandra', 'Oracle DB', 'SQL Server', 'DynamoDB', 'Firebase', 'Firestore', 'Supabase'}
        fw_set = {'React', 'Angular', 'Vue.js', 'Next.js', 'Node.js', 'Express.js', 'Django', 'Flask', 'FastAPI', 'Spring Boot', 'Spring', 'Laravel', 'Redux', 'Bootstrap', 'Tailwind CSS', 'Svelte', 'Nuxt.js', 'ASP.NET', '.NET', 'Ruby on Rails'}
        cloud_set = {'AWS', 'Azure', 'GCP', 'Vercel', 'Heroku', 'Netlify', 'Cloud Computing'}
        devops_set = {'Docker', 'Kubernetes', 'Jenkins', 'GitHub Actions', 'GitLab CI', 'CI/CD', 'Nginx', 'Apache', 'Linux', 'Terraform', 'Ansible', 'Git', 'GitHub', 'Postman'}
        arch_set = {'Microservices', 'Microservices Architecture', 'API Design', 'System Design', 'Design Patterns', 'SOLID Principles', 'OOP', 'Data Structures', 'Algorithms', 'Data Structures & Algorithms', 'RAG', 'Retrieval-Augmented Generation', 'Unit Testing'}
        role_terms = {'full stack developer', 'full stack software engineer', 'software engineer', 'backend engineer', 'backend developer', 'frontend engineer', 'frontend developer', 'devops engineer', 'data engineer'}

        categorized = {
            "target_role": [],
            "languages": [],
            "frameworks": [],
            "databases": [],
            "cloud": [],
            "devops": [],
            "architecture": [],
            "other_technical": []
        }

        all_gaps = list(dict.fromkeys(missing_tech + missing_phrases))

        for item in all_gaps:
            item_lower = item.lower()

            # Check if job title/role
            if any(rt in item_lower for rt in role_terms):
                categorized["target_role"].append({
                    "title": item,
                    "type": "Target Role Alignment",
                    "recommendation": f"Target role '{item}' requires stronger representation of core experience and stack."
                })
            elif item in lang_set:
                categorized["languages"].append({"skill": item, "recommendation": f"Develop practical code samples in {item}."})
            elif item in db_set:
                categorized["databases"].append({"skill": item, "recommendation": f"Gain hands-on database experience with {item}."})
            elif item in fw_set:
                categorized["frameworks"].append({"skill": item, "recommendation": f"Build a practical project using {item}."})
            elif item in cloud_set:
                categorized["cloud"].append({"skill": item, "recommendation": f"Explore cloud deployment workflows using {item}."})
            elif item in devops_set:
                categorized["devops"].append({"skill": item, "recommendation": f"Practice CI/CD and containerization with {item}."})
            elif item in arch_set:
                categorized["architecture"].append({"skill": item, "recommendation": f"Apply {item} principles to project architecture."})
            else:
                categorized["other_technical"].append({"skill": item, "recommendation": f"Gain familiarity with {item}."})

        return categorized

    @classmethod
    def extract_all_skills(cls, text):
        cls._ensure_init()
        tech = sorted(set(cls.extract_technical_skills(text).values()))
        soft = sorted(set(cls.extract_soft_skills(text).values()))
        return {
            "technical_skills": tech,
            "soft_skills": soft
        }


