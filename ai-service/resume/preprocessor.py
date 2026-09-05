import re

class ResumePreprocessor:
    """Preprocesses and normalizes resume & job description text."""

    COMMON_STOPWORDS = {
        "a", "an", "the", "and", "or", "but", "if", "because", "as", "what", "which",
        "this", "that", "these", "those", "then", "just", "so", "than", "such", "both",
        "through", "about", "against", "between", "into", "throughout", "during", "before",
        "after", "above", "below", "to", "from", "up", "upon", "down", "in", "out", "on",
        "off", "over", "under", "again", "further", "once", "here", "there", "when",
        "where", "why", "how", "all", "any", "both", "each", "few", "more", "most",
        "other", "some", "such", "no", "nor", "not", "only", "own", "same", "so",
        "than", "too", "very", "can", "will", "should", "now", "i", "me", "my",
        "myself", "we", "our", "ours", "ourselves", "you", "your", "yours", "he",
        "him", "his", "she", "her", "hers", "it", "its", "they", "them", "their"
    }

    @staticmethod
    def normalize_text(text):
        """Lowercase, remove punctuation except special tech symbols (C++, C#, .NET, Node.js)."""
        if not text:
            return ""

        text = text.lower()
        # Protect special symbols like c++, c#, .net, node.js
        text = re.sub(r'c\+\+', 'cplusplus', text)
        text = re.sub(r'c\#', 'csharp', text)
        text = re.sub(r'\.net', 'dotnet', text)
        text = re.sub(r'node\.js', 'nodejs', text)
        text = re.sub(r'react\.js', 'reactjs', text)
        text = re.sub(r'vue\.js', 'vuejs', text)

        # Remove non-alphanumeric chars keeping spaces
        text = re.sub(r'[^a-z0-9\s]', ' ', text)
        text = re.sub(r'\s+', ' ', text).strip()

        # Revert protected terms
        text = text.replace('cplusplus', 'c++')
        text = text.replace('csharp', 'c#')
        text = text.replace('dotnet', '.net')
        text = text.replace('nodejs', 'node.js')
        text = text.replace('reactjs', 'react.js')
        text = text.replace('vuejs', 'vue.js')

        return text

    @staticmethod
    def tokenize(text):
        """Tokenize text into lowercase words excluding common stopwords."""
        normalized = ResumePreprocessor.normalize_text(text)
        tokens = [w for w in normalized.split() if w not in ResumePreprocessor.COMMON_STOPWORDS and len(w) > 1]
        return tokens

    @staticmethod
    def detect_sections(text):
        """Identify present standard sections in a resume."""
        if not text:
            return {}

        text_lower = text.lower()
        sections = {
            "contact": bool(re.search(r'\b(email|phone|linkedin|github|contact|mobile|address)\b', text_lower)),
            "summary": bool(re.search(r'\b(summary|objective|profile|about me|about)\b', text_lower)),
            "education": bool(re.search(r'\b(education|academic|qualification|degree|university|college|b\.tech|m\.tech|bca|mca|bs|ms)\b', text_lower)),
            "experience": bool(re.search(r'\b(experience|work|employment|internship|history|role|job|company)\b', text_lower)),
            "projects": bool(re.search(r'\b(projects|key projects|academic projects|personal projects)\b', text_lower)),
            "skills": bool(re.search(r'\b(skills|technical skills|technologies|expertise|competencies|tools)\b', text_lower)),
            "certifications": bool(re.search(r'\b(certifications|certificates|courses|achievements|awards|honors)\b', text_lower))
        }
        return sections
