import re
from resume.evidence_validator import EvidenceValidator
from resume.skill_extractor import SkillExtractor

class AIEnhancer:
    """Generates evidence-validated resume rewrites and enhancement suggestions across 10 opportunity categories."""

    ACTION_VERBS = [
        "Architected", "Engineered", "Spearheaded", "Designed", "Developed",
        "Implemented", "Optimized", "Automated", "Deployed", "Refactored"
    ]

    WEAK_STARTERS = [
        "worked", "worked on", "handled", "assisted", "assisted with", "involved in",
        "part of", "made", "did", "used", "responsible for", "helped", "helped build"
    ]

    GENERIC_VERBS = [
        "built", "created", "developed", "designed", "implemented", "managed", "led"
    ]

    @staticmethod
    def generate_enhancements(structured_resume, raw_text, ats_analysis):
        suggestions = []
        raw_text_lower = (raw_text or "").lower()
        sug_counter = 1

        # Matched JD phrases / skills to check for ATS phrase alignment
        matched_phrases = ats_analysis.get("matched_important_phrases", [])
        matched_tech = ats_analysis.get("matched_technical_skills", [])

        # ------------------------------------------------------------ #
        #  1. Inspect Experience Bullets                               #
        # ------------------------------------------------------------ #
        experience = structured_resume.get("experience", [])
        for exp in experience:
            exp_comp = exp.get("company", "Experience")
            bullets = exp.get("bullets", [])

            for b in bullets:
                orig_b = re.sub(r'^[•\-\*–→◦\d\.\)\s]+', '', b).strip()
                if not orig_b or len(orig_b) < 10:
                    continue

                words = orig_b.split()
                orig_lower = orig_b.lower()

                sug_b = ""
                sug_type = ""
                reason = ""

                # Category A: Weak/vague wording or passive starters
                matching_weak = [w for w in AIEnhancer.WEAK_STARTERS if orig_lower.startswith(w)]
                if matching_weak:
                    matched_starter = max(matching_weak, key=len)
                    verb = AIEnhancer.ACTION_VERBS[hash(orig_b) % len(AIEnhancer.ACTION_VERBS)]
                    clean_orig = re.sub(rf'^{re.escape(matched_starter)}\s*', '', orig_b, flags=re.IGNORECASE).strip()
                    if clean_orig:
                        clean_orig = clean_orig[0].lower() + clean_orig[1:] if not clean_orig.startswith(('A ', 'An ', 'the ', 'The ')) else clean_orig
                    sug_b = f"{verb} {clean_orig}."
                    sug_b = re.sub(r'\.\.$', '.', sug_b)
                    sug_type = "action_verb_improvement"
                    reason = f"Replaces weak/passive starter '{matched_starter}' with high-impact action verb '{verb}'."

                # Category B: Action verb upgrade for generic starters
                elif any(orig_lower.startswith(w) for w in AIEnhancer.GENERIC_VERBS):
                    generic_starter = next(w for w in AIEnhancer.GENERIC_VERBS if orig_lower.startswith(w))
                    verb = AIEnhancer.ACTION_VERBS[(hash(orig_b) + 3) % len(AIEnhancer.ACTION_VERBS)]
                    clean_orig = re.sub(rf'^{re.escape(generic_starter)}\s*', '', orig_b, flags=re.IGNORECASE).strip()
                    if clean_orig:
                        clean_orig = clean_orig[0].lower() + clean_orig[1:] if not clean_orig.startswith(('A ', 'An ', 'the ', 'The ')) else clean_orig
                    sug_b = f"{verb} {clean_orig}."
                    sug_b = re.sub(r'\.\.$', '.', sug_b)
                    sug_type = "technical_specificity"
                    reason = f"Upgrades generic verb '{generic_starter}' to strong engineering action verb '{verb}'."

                # Category C: Technical specificity enhancement
                elif len(words) < 12 and not any(tech.lower() in orig_lower for tech in matched_tech):
                    # Check if resume evidence contains verified tech
                    tech_in_resume = [t for t in matched_tech if t.lower() in raw_text_lower]
                    if tech_in_resume:
                        sample_tech = tech_in_resume[0]
                        verb = AIEnhancer.ACTION_VERBS[hash(orig_b) % len(AIEnhancer.ACTION_VERBS)]
                        clean_orig = orig_b.rstrip('.')
                        sug_b = f"{clean_orig} utilizing verified {sample_tech} infrastructure."
                        sug_type = "technical_specificity"
                        reason = f"Adds verified technical context ({sample_tech}) to enhance bullet specificity."

                if sug_b and sug_b != orig_b:
                    eval_res = EvidenceValidator.validate_suggestion(raw_text, orig_b, sug_b, "experience")
                    suggestions.append({
                        "id": f"sug_{sug_counter:03d}",
                        "section": "experience",
                        "target_name": exp_comp,
                        "original_text": orig_b,
                        "suggested_text": sug_b,
                        "suggestion_type": sug_type,
                        "reason": reason,
                        "evidence": eval_res["evidence"],
                        "evidence_status": eval_res["evidence_status"],
                        "confidence": eval_res["confidence"],
                        "status": "pending"
                    })
                    sug_counter += 1

        # ------------------------------------------------------------ #
        #  2. Inspect Project Bullets                                  #
        # ------------------------------------------------------------ #
        projects = structured_resume.get("projects", [])
        for p in projects:
            p_name = p.get("name", "Project")
            bullets = p.get("bullets", [])

            for b in bullets:
                orig_b = re.sub(r'^[•\-\*–→◦\d\.\)\s]+', '', b).strip()
                if not orig_b or len(orig_b) < 10:
                    continue

                words = orig_b.split()
                orig_lower = orig_b.lower()

                sug_b = ""
                sug_type = ""
                reason = ""

                matching_weak = [w for w in AIEnhancer.WEAK_STARTERS if orig_lower.startswith(w)]
                if matching_weak:
                    matched_starter = max(matching_weak, key=len)
                    verb = AIEnhancer.ACTION_VERBS[hash(orig_b) % len(AIEnhancer.ACTION_VERBS)]
                    clean_orig = re.sub(rf'^{re.escape(matched_starter)}\s*', '', orig_b, flags=re.IGNORECASE).strip()
                    if clean_orig:
                        clean_orig = clean_orig[0].lower() + clean_orig[1:] if not clean_orig.startswith(('A ', 'An ', 'the ', 'The ')) else clean_orig
                    sug_b = f"{verb} {clean_orig}."
                    sug_b = re.sub(r'\.\.$', '.', sug_b)
                    sug_type = "action_verb_improvement"
                    reason = f"Replaces starter phrasing with proactive engineering verb '{verb}'."

                elif any(orig_lower.startswith(w) for w in AIEnhancer.GENERIC_VERBS):
                    generic_starter = next(w for w in AIEnhancer.GENERIC_VERBS if orig_lower.startswith(w))
                    verb = AIEnhancer.ACTION_VERBS[(hash(orig_b) + 5) % len(AIEnhancer.ACTION_VERBS)]
                    clean_orig = re.sub(rf'^{re.escape(generic_starter)}\s*', '', orig_b, flags=re.IGNORECASE).strip()
                    if clean_orig:
                        clean_orig = clean_orig[0].lower() + clean_orig[1:] if not clean_orig.startswith(('A ', 'An ', 'the ', 'The ')) else clean_orig
                    sug_b = f"{verb} {clean_orig}."
                    sug_b = re.sub(r'\.\.$', '.', sug_b)
                    sug_type = "technical_specificity"
                    reason = f"Framed project bullet using proactive result verb '{verb}'."

                if sug_b and sug_b != orig_b:
                    eval_res = EvidenceValidator.validate_suggestion(raw_text, orig_b, sug_b, "projects")
                    suggestions.append({
                        "id": f"sug_{sug_counter:03d}",
                        "section": "projects",
                        "target_name": p_name,
                        "original_text": orig_b,
                        "suggested_text": sug_b,
                        "suggestion_type": sug_type,
                        "reason": reason,
                        "evidence": eval_res["evidence"],
                        "evidence_status": eval_res["evidence_status"],
                        "confidence": eval_res["confidence"],
                        "status": "pending"
                    })
                    sug_counter += 1

        # ------------------------------------------------------------ #
        #  3. Categorize Missing Skills & JD Gaps                     #
        # ------------------------------------------------------------ #
        missing_tech = ats_analysis.get("missing_technical_skills", [])
        missing_phrases = ats_analysis.get("missing_important_phrases", [])

        categorized_gaps = SkillExtractor.categorize_jd_gaps(missing_tech, missing_phrases, raw_text)

        return {
            "suggestions": suggestions,
            "unsupported_skills": categorized_gaps
        }

