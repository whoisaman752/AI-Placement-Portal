import re
from resume.skill_extractor import SkillExtractor

class EvidenceValidator:
    """Evaluates whether AI suggestions or JD requirements are supported by original resume evidence."""

    @staticmethod
    def validate_suggestion(original_resume_text, original_text, suggested_text, section):
        if not original_resume_text:
            original_resume_text = ""

        orig_lower = original_resume_text.lower()
        sug_lower = suggested_text.lower()

        # Extract entities / terms from suggested text
        sug_skills = SkillExtractor.extract_all_skills(suggested_text).get("technical_skills", [])

        # Extract skills from original resume text using normalized SkillExtractor
        orig_skills = set(SkillExtractor.extract_all_skills(original_resume_text).get("technical_skills", []))

        # Check if suggested text contains new technical skills not in original resume
        unsupported_skills = []
        for skill in sug_skills:
            if skill not in orig_skills:
                pattern = r'(?<![a-zA-Z0-9_#+])' + re.escape(skill.lower()) + r'(?![a-zA-Z0-9_#+])'
                if not re.search(pattern, orig_lower):
                    unsupported_skills.append(skill)


        # Check for fabricated metrics / numbers ($X, X%, X+ users, 50,000+ users)
        metric_pattern = r'\b(\d[\d,]*%\b|\$\d[\d,]*|\d[\d,]*\+?\s*(?:users|clients|requests|servers|percent|x|active users))\b'
        sug_metrics = re.findall(metric_pattern, sug_lower)
        orig_metrics = re.findall(metric_pattern, orig_lower)

        unsupported_metrics = [m for m in sug_metrics if m not in orig_metrics]

        if unsupported_skills or unsupported_metrics:
            return {
                "evidence_status": "UNSUPPORTED",
                "confidence": 0.20,
                "evidence": [],
                "unsupported_items": unsupported_skills + unsupported_metrics,
                "reason": "Suggestion contains technical skills or metrics not present in original resume."
            }

        # Check for phrase / evidence overlap
        words = [w for w in re.findall(r'\b[a-zA-Z]{3,}\b', original_text.lower())]
        matched_words = [w for w in words if w in orig_lower]

        if len(words) == 0:
            status = "SUPPORTED"
            confidence = 1.0
        elif len(matched_words) / len(words) >= 0.7:
            status = "SUPPORTED"
            confidence = 0.95
        elif len(matched_words) / len(words) >= 0.3:
            status = "PARTIALLY_SUPPORTED"
            confidence = 0.70
        else:
            status = "UNSUPPORTED"
            confidence = 0.40

        return {
            "evidence_status": status,
            "confidence": round(confidence, 2),
            "evidence": matched_words[:5],
            "unsupported_items": [],
            "reason": f"Evidence match ratio: {len(matched_words)}/{len(words)} terms verified."
        }

    @staticmethod
    def evaluate_jd_gaps(original_resume_text, missing_skills, missing_phrases):
        """Categorize missing JD skills/phrases as supported vs unsupported recommendations."""
        orig_lower = (original_resume_text or "").lower()

        supported_gaps = []
        unsupported_gaps = []

        for skill in missing_skills + missing_phrases:
            pattern = r'(?<![a-zA-Z0-9_#+])' + re.escape(skill.lower()) + r'(?![a-zA-Z0-9_#+])'
            if re.search(pattern, orig_lower):
                supported_gaps.append(skill)
            else:
                unsupported_gaps.append(skill)

        return {
            "supported_gaps": supported_gaps,
            "unsupported_gaps": unsupported_gaps
        }
