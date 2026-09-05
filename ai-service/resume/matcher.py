import math
import re
from collections import Counter
from resume.preprocessor import ResumePreprocessor
from resume.skill_extractor import SkillExtractor

# Optional import for sklearn
try:
    from sklearn.feature_extraction.text import TfidfVectorizer
    from sklearn.metrics.pairwise import cosine_similarity
    HAS_SKLEARN = True
except ImportError:
    HAS_SKLEARN = False


class ResumeMatcher:
    """Calculates TF-IDF Cosine Similarity and extracts skill-aware keywords.

    Key change from previous version:
    - extract_keywords() is replaced by extract_jd_skill_keywords() which uses
      SkillExtractor to produce only meaningful technical/domain keywords.
    - Generic JD prose (Overview, Seeking, Modern, Server, Side …) is NEVER
      returned as a keyword because:
        1. It is not in TECHNICAL_SKILLS / IMPORTANT_PHRASES.
        2. It is blocked by PROSE_STOPWORDS in SkillExtractor.
    """

    @staticmethod
    def calculate_similarity(resume_text, jd_text):
        """Calculate TF-IDF Cosine Similarity percentage (0 to 100)."""
        if not resume_text or not jd_text:
            return 0.0

        clean_resume = ResumePreprocessor.normalize_text(resume_text)
        clean_jd = ResumePreprocessor.normalize_text(jd_text)

        if not clean_resume or not clean_jd:
            return 0.0

        if HAS_SKLEARN:
            try:
                vectorizer = TfidfVectorizer(ngram_range=(1, 2), stop_words='english')
                tfidf_matrix = vectorizer.fit_transform([clean_resume, clean_jd])
                similarity = cosine_similarity(tfidf_matrix[0:1], tfidf_matrix[1:2])[0][0]
                return round(float(similarity) * 100.0, 2)
            except Exception:
                pass  # Fall through to pure python TF-IDF

        # Pure Python TF-IDF Cosine Similarity
        return ResumeMatcher._pure_python_tfidf_similarity(clean_resume, clean_jd)

    @staticmethod
    def _pure_python_tfidf_similarity(doc1, doc2):
        """Pure Python Cosine Similarity using TF-IDF term weights."""
        tokens1 = doc1.split()
        tokens2 = doc2.split()

        all_terms = list(set(tokens1 + tokens2))
        if not all_terms:
            return 0.0

        doc_count = 2
        df = {}
        for term in all_terms:
            count = 0
            if term in tokens1: count += 1
            if term in tokens2: count += 1
            df[term] = count

        idf = {term: math.log((doc_count + 1) / (df[term] + 1)) + 1 for term in all_terms}

        tf1 = Counter(tokens1)
        tf2 = Counter(tokens2)

        vec1 = [tf1[t] * idf[t] for t in all_terms]
        vec2 = [tf2[t] * idf[t] for t in all_terms]

        dot_product = sum(v1 * v2 for v1, v2 in zip(vec1, vec2))
        mag1 = math.sqrt(sum(v * v for v in vec1))
        mag2 = math.sqrt(sum(v * v for v in vec2))

        if mag1 == 0 or mag2 == 0:
            return 0.0

        similarity = dot_product / (mag1 * mag2)
        # Scaled to realistic ATS range
        scaled_sim = min(similarity * 150.0, 100.0)
        return round(float(scaled_sim), 2)

    @staticmethod
    def extract_jd_skill_keywords(jd_text, resume_text=""):
        """Extract ONLY meaningful skill/phrase keywords from the JD.

        Uses SkillExtractor to pull technical skills + important phrases that
        the JD explicitly mentions. Generic prose is never included.

        Returns:
            jd_keywords  – set of display-name strings from JD
            resume_keywords – set of display-name strings from resume
        """
        # Technical skills
        jd_tech = SkillExtractor.extract_technical_skills(jd_text)
        resume_tech = SkillExtractor.extract_technical_skills(resume_text) if resume_text else {}

        # Important phrases
        jd_phrases = SkillExtractor.extract_important_phrases(jd_text)
        resume_phrases = SkillExtractor.extract_important_phrases(resume_text) if resume_text else {}

        jd_keywords = set(jd_tech.values()) | set(jd_phrases.values())
        resume_keywords = set(resume_tech.values()) | set(resume_phrases.values())

        return jd_keywords, resume_keywords

    @staticmethod
    def compare_keywords(resume_text, jd_text):
        """Compare skill-level keywords between resume and JD.

        This replaces the old raw-token comparison. Only technical skills and
        important domain phrases from SkillExtractor are treated as keywords.
        Generic JD prose (Overview, Seeking, Server, Side …) is excluded.
        """
        jd_keywords, resume_keywords = ResumeMatcher.extract_jd_skill_keywords(
            jd_text, resume_text
        )

        matched = []
        missing = []

        for kw in jd_keywords:
            if kw in resume_keywords:
                matched.append(kw)
            else:
                missing.append(kw)

        matched_sorted = sorted(set(matched))
        missing_sorted = sorted(set(missing))

        match_score = (len(matched_sorted) / max(len(jd_keywords), 1)) * 100.0

        return {
            "keyword_match_score": round(match_score, 2),
            "matched_keywords": matched_sorted,
            "missing_keywords": missing_sorted,
        }
