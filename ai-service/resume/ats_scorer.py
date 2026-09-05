import re
from resume.preprocessor import ResumePreprocessor
from resume.skill_extractor import SkillExtractor
from resume.matcher import ResumeMatcher


class ATSScorer:
    """Calculates overall ATS Score & category breakdowns based on the 5-part weighted model:

       Weight distribution (updated):
       - Technical Skill Match:           50%
       - Important Keyword/Phrase Match:  15%
       - JD Semantic Similarity:          20%
       - Resume Structure:                10%
       - Role Alignment / Experience:      5%

    The score reflects actual resume-JD evidence. No artificial clamping to a
    target range. Generic JD prose never influences the score.
    """

    @staticmethod
    def calculate_structure_score(resume_text):
        """Evaluate resume structural completeness (10% weight)."""
        sections = ResumePreprocessor.detect_sections(resume_text)
        score = 0.0

        # Essential sections evaluation
        if sections.get("contact"):      score += 20.0
        if sections.get("education"):    score += 20.0
        if sections.get("skills"):       score += 25.0
        if sections.get("experience") or sections.get("projects"): score += 25.0
        if sections.get("summary") or sections.get("certifications"): score += 10.0

        # Word count & formatting health
        words = len(resume_text.split())
        if words < 100:
            score *= 0.5     # Too brief
        elif words > 1500:
            score *= 0.85    # Excessively verbose

        return round(min(score, 100.0), 2)

    @staticmethod
    def calculate_experience_score(resume_text, jd_text):
        """Evaluate experience & relevance indicators (5% weight)."""
        score = 50.0  # Baseline for student/entry-level

        text_lower = resume_text.lower()

        # Quantitative metrics / numbers (%, $, numbers) indicating impact
        metrics = re.findall(
            r'\b(\d+%\b|\$\d+|\d+\s*years?|\d+\s*months?|\d+\+?\s*projects?)\b',
            text_lower
        )
        if len(metrics) >= 3:
            score += 25.0
        elif len(metrics) >= 1:
            score += 15.0

        # Strong action verbs
        action_verbs = [
            "developed", "built", "engineered", "designed", "implemented", "managed",
            "created", "led", "optimized", "increased", "reduced", "automated",
            "deployed", "architected", "analyzed", "collaborated",
        ]
        verb_count = sum(1 for verb in action_verbs if verb in text_lower)
        if verb_count >= 5:
            score += 25.0
        elif verb_count >= 2:
            score += 15.0

        return round(min(score, 100.0), 2)

    @staticmethod
    def evaluate(resume_text, jd_text):
        """Perform full ATS analysis and generate actionable feedback.

        Returns a dict with:
          ats_score, skill_match_score, keyword_match_score,
          jd_similarity_score, structure_score, experience_score,
          matched_technical_skills, missing_technical_skills,
          matched_important_phrases, missing_important_phrases,
          matched_soft_skills, missing_soft_skills,
          matched_skills (legacy), missing_skills (legacy),
          matched_keywords, missing_keywords,
          suggestions
        """
        if not resume_text or not jd_text:
            return {
                "ats_score": 0.0,
                "skill_match_score": 0.0,
                "keyword_match_score": 0.0,
                "jd_similarity_score": 0.0,
                "structure_score": 0.0,
                "experience_score": 0.0,
                # Five categories
                "matched_technical_skills": [],
                "missing_technical_skills": [],
                "matched_important_phrases": [],
                "missing_important_phrases": [],
                "matched_soft_skills": [],
                "missing_soft_skills": [],
                # Legacy
                "matched_skills": [],
                "missing_skills": [],
                "matched_keywords": [],
                "missing_keywords": [],
                "suggestions": ["Please provide both a valid resume and a target job description."],
            }

        # ------------------------------------------------------------ #
        #  1. Technical Skill Match Score  (50% weight)                 #
        # ------------------------------------------------------------ #
        skill_res = SkillExtractor.compare_skills(resume_text, jd_text)

        if skill_res["jd_skill_count"] > 0:
            skill_match_score = round(
                (skill_res["matched_count"] / skill_res["jd_skill_count"]) * 100.0, 2
            )
        else:
            # No explicit technical skills detected in JD — neutral score
            skill_match_score = 50.0

        # ------------------------------------------------------------ #
        #  2. Important Keyword/Phrase Match Score  (15% weight)        #
        # ------------------------------------------------------------ #
        # Keyword score is driven purely by skill-aware extraction —
        # generic prose is excluded at the SkillExtractor level.
        kw_res = ResumeMatcher.compare_keywords(resume_text, jd_text)
        keyword_match_score = kw_res["keyword_match_score"]

        # ------------------------------------------------------------ #
        #  3. JD Semantic Similarity  (20% weight)                      #
        # ------------------------------------------------------------ #
        jd_similarity_score = ResumeMatcher.calculate_similarity(resume_text, jd_text)

        # ------------------------------------------------------------ #
        #  4. Resume Structure Score  (10% weight)                      #
        # ------------------------------------------------------------ #
        structure_score = ATSScorer.calculate_structure_score(resume_text)

        # ------------------------------------------------------------ #
        #  5. Role Alignment / Experience Score  (5% weight)            #
        # ------------------------------------------------------------ #
        experience_score = ATSScorer.calculate_experience_score(resume_text, jd_text)

        # ------------------------------------------------------------ #
        #  Composite Weighted ATS Score (0–100, no artificial clamping) #
        # ------------------------------------------------------------ #
        ats_score = (
            (skill_match_score   * 0.50) +
            (keyword_match_score * 0.15) +
            (jd_similarity_score * 0.20) +
            (structure_score     * 0.10) +
            (experience_score    * 0.05)
        )
        ats_score = round(min(max(ats_score, 0.0), 100.0), 2)

        # ------------------------------------------------------------ #
        #  Actionable Suggestions                                        #
        # ------------------------------------------------------------ #
        suggestions = []

        missing_tech = skill_res["missing_technical_skills"]
        missing_phrases = skill_res["missing_important_phrases"]
        missing_soft = skill_res["missing_soft_skills"]

        if missing_tech:
            top_missing = ", ".join(missing_tech[:5])
            suggestions.append(
                f"Add missing technical skills explicitly required by the JD: {top_missing}."
            )

        if missing_phrases:
            top_phrases = ", ".join(missing_phrases[:4])
            suggestions.append(
                f"Incorporate these important domain phrases into your resume: {top_phrases}."
            )

        if missing_soft:
            soft_list = ", ".join(missing_soft[:3])
            suggestions.append(
                f"Highlight soft skills valued by the employer: {soft_list}."
            )

        sections = ResumePreprocessor.detect_sections(resume_text)
        if not sections.get("summary"):
            suggestions.append(
                "Add a concise Professional Summary / Objective at the top of your resume."
            )
        if not sections.get("skills"):
            suggestions.append(
                "Create a dedicated 'Technical Skills' section with clear categories "
                "(Languages, Frameworks, Tools)."
            )

        words = len(resume_text.split())
        if words < 150:
            suggestions.append(
                "Your resume content appears brief. Expand on your project details and responsibilities."
            )
        elif words > 1000:
            suggestions.append(
                "Keep your resume concise (1–2 pages max) to improve human readability."
            )

        metrics = re.findall(r'\b(\d+%\b|\$\d+|\d+\s*years?)\b', resume_text.lower())
        if not metrics:
            suggestions.append(
                "Quantify your achievements using measurable metrics "
                "(e.g., 'Improved performance by 30%', 'Served 500+ users')."
            )

        if not suggestions:
            suggestions.append("Great job! Your resume aligns very well with the target Job Description.")

        return {
            "ats_score": ats_score,
            "skill_match_score": skill_match_score,
            "keyword_match_score": keyword_match_score,
            "jd_similarity_score": jd_similarity_score,
            "structure_score": structure_score,
            "experience_score": experience_score,
            # Five categories
            "matched_technical_skills": skill_res["matched_technical_skills"],
            "missing_technical_skills": skill_res["missing_technical_skills"],
            "matched_important_phrases": skill_res["matched_important_phrases"],
            "missing_important_phrases": skill_res["missing_important_phrases"],
            "matched_soft_skills": skill_res["matched_soft_skills"],
            "missing_soft_skills": skill_res["missing_soft_skills"],
            # Legacy flat lists (used by DB / PHP fallback)
            "matched_skills": skill_res["matched_skills"],
            "missing_skills": skill_res["missing_skills"],
            # Keyword-level (skill-aware, no prose)
            "matched_keywords": kw_res["matched_keywords"],
            "missing_keywords": kw_res["missing_keywords"],
            "suggestions": suggestions,
        }
