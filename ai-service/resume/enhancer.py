import re
from resume.evidence_validator import EvidenceValidator
from resume.skill_extractor import SkillExtractor

class AIEnhancer:
    """Generates evidence-validated resume rewrites and enhancement suggestions."""

    ACTION_VERBS = [
        "Architected", "Built", "Designed", "Developed", "Engineered", "Implemented",
        "Optimized", "Spearheaded", "Automated", "Created", "Deployed", "Refactored"
    ]

    @staticmethod
    def generate_enhancements(structured_resume, raw_text, ats_analysis):
        suggestions = []
        raw_text_lower = raw_text.lower()

        # 1. Inspect Projects Section for Wording Enhancements
        projects = structured_resume.get("projects", [])
        for p in projects:
            p_name = p.get("name", "Project")
            bullets = p.get("bullets", [])

            for b in bullets:
                orig_b = re.sub(r'^[•\-\*\d\.\s]+', '', b).strip()
                if not orig_b:
                    continue

                # Check if bullet begins with a weak verb or passive phrasing
                words = orig_b.split()
                weak_starters = ["worked", "made", "did", "helped", "used", "created", "built"]

                if any(orig_b.lower().startswith(w) for w in weak_starters) or len(words) < 8:
                    # Upgrade wording using strong action verb + tech present in original text
                    tech_in_b = [s for s in SkillExtractor.extract_all_skills(orig_b).get("technical_skills", [])]

                    # Ensure we ONLY use tech found in raw_text!
                    valid_tech = [t for t in tech_in_b if t.lower() in raw_text_lower]

                    verb = AIEnhancer.ACTION_VERBS[hash(orig_b) % len(AIEnhancer.ACTION_VERBS)]
                    tech_str = f" using {', '.join(valid_tech)}" if valid_tech else ""

                    clean_orig = re.sub(r'^(worked on|made|did|helped build|created a|created|built a|built)\s*', '', orig_b, flags=re.IGNORECASE).strip()
                    if clean_orig:
                        clean_orig = clean_orig[0].upper() + clean_orig[1:]

                    sug_b = f"{verb} {clean_orig}{tech_str}."
                    sug_b = re.sub(r'\.\.$', '.', sug_b)

                    eval_res = EvidenceValidator.validate_suggestion(raw_text, orig_b, sug_b, "projects")

                    suggestions.append({
                        "section": "projects",
                        "target_name": p_name,
                        "original_text": orig_b,
                        "suggested_text": sug_b,
                        "suggestion_type": "impact_wording",
                        "reason": f"Replaces weak phrasing with strong action verb '{verb}' and highlights verified technology.",
                        "evidence": eval_res["evidence"],
                        "evidence_status": eval_res["evidence_status"],
                        "confidence": eval_res["confidence"],
                        "status": "pending"
                    })

        # 2. Inspect Experience Section
        experience = structured_resume.get("experience", [])
        for exp in experience:
            exp_comp = exp.get("company", "Experience")
            bullets = exp.get("bullets", [])

            for b in bullets:
                orig_b = re.sub(r'^[•\-\*\d\.\s]+', '', b).strip()
                if not orig_b:
                    continue
                words = orig_b.split()
                if any(orig_b.lower().startswith(w) for w in ["worked", "responsible for", "handled", "assisted"]):
                    verb = AIEnhancer.ACTION_VERBS[(hash(orig_b) + 1) % len(AIEnhancer.ACTION_VERBS)]
                    clean_orig = re.sub(r'^(worked on|responsible for|handled|assisted with)\s*', '', orig_b, flags=re.IGNORECASE).strip()
                    if clean_orig:
                        clean_orig = clean_orig[0].upper() + clean_orig[1:]

                    sug_b = f"{verb} {clean_orig}."
                    sug_b = re.sub(r'\.\.$', '.', sug_b)

                    eval_res = EvidenceValidator.validate_suggestion(raw_text, orig_b, sug_b, "experience")

                    suggestions.append({
                        "section": "experience",
                        "target_name": exp_comp,
                        "original_text": orig_b,
                        "suggested_text": sug_b,
                        "suggestion_type": "action_verb",
                        "reason": f"Replaces passive duty description with proactive result verb '{verb}'.",
                        "evidence": eval_res["evidence"],
                        "evidence_status": eval_res["evidence_status"],
                        "confidence": eval_res["confidence"],
                        "status": "pending"
                    })

        # 3. Categorize Missing Skills / Phrases (Anti-Fabrication Guardrail)
        missing_tech = ats_analysis.get("missing_technical_skills", [])
        missing_phrases = ats_analysis.get("missing_important_phrases", [])

        unsupported_skills = []
        for s in missing_tech + missing_phrases:
            pattern = r'(?<![a-zA-Z0-9_#+])' + re.escape(s.lower()) + r'(?![a-zA-Z0-9_#+])'
            if not re.search(pattern, raw_text_lower):
                unsupported_skills.append({
                    "skill": s,
                    "evidence_status": "UNSUPPORTED",
                    "recommendation": f"Develop or gain practical experience with {s} before claiming it on your resume."
                })

        return {
            "suggestions": suggestions,
            "unsupported_skills": unsupported_skills
        }
