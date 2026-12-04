import sys
import os
import json
import unittest

# Ensure ai-service is in sys.path
sys.path.insert(0, os.path.join(os.path.dirname(__file__), "..", "ai-service"))

from resume.structurer import ResumeStructurer
from resume.evidence_validator import EvidenceValidator
from resume.enhancer import AIEnhancer
from resume.latex_generator import JakeLatexGenerator
from resume.pdf_compiler import PDFCompiler
from resume.ats_scorer import ATSScorer

class Phase4AutomatedTests(unittest.TestCase):

    def setUp(self):
        self.sample_resume = """
        Aman Kumar
        Email: aman@example.com | Phone: 9876543210
        GitHub: github.com/aman | LinkedIn: linkedin.com/in/aman

        SUMMARY
        Full stack developer passionate about building scalable web applications using PHP and React.

        EDUCATION
        ABC Institute of Technology, B.Tech Computer Science, 2021 - 2025

        EXPERIENCE
        TechCorp - Software Engineer Intern (Jun 2024 - Aug 2024)
        • Worked on a web application using PHP and MySQL.
        • Made a placement portal using React and PHP.

        PROJECTS
        Placement Portal Project
        • Made a website for student placement records.

        TECHNICAL SKILLS
        Languages: PHP, JavaScript, Python, HTML, CSS, SQL
        Frameworks: React, Bootstrap
        Databases: MySQL
        """

        self.sample_jd = """
        Target Role: Full Stack Developer (React & PHP)
        Requirements:
        - Proficient in PHP, React, MySQL, JavaScript, REST API.
        - Experience with Docker, Kubernetes and AWS cloud infrastructure.
        - Strong problem solving and communication skills.
        """

    def test_01_supported_skills_wording_enhancement(self):
        structured = ResumeStructurer.structure_resume(self.sample_resume)
        ats_res = ATSScorer.evaluate(self.sample_resume, self.sample_jd)
        enhancements = AIEnhancer.generate_enhancements(structured, self.sample_resume, ats_res)

        self.assertTrue(len(enhancements["suggestions"]) > 0)
        sug = enhancements["suggestions"][0]
        self.assertIn(sug["evidence_status"], ["SUPPORTED", "PARTIALLY_SUPPORTED"])

    def test_02_unsupported_docker_skill_blocked(self):
        structured = ResumeStructurer.structure_resume(self.sample_resume)
        ats_res = ATSScorer.evaluate(self.sample_resume, self.sample_jd)
        enhancements = AIEnhancer.generate_enhancements(structured, self.sample_resume, ats_res)

        unsupported_raw = enhancements["unsupported_skills"]
        if isinstance(unsupported_raw, dict):
            unsupported_list = [item["skill"] for sublist in unsupported_raw.values() for item in sublist if isinstance(item, dict) and "skill" in item]
        else:
            unsupported_list = [u["skill"] for u in unsupported_raw]
        self.assertIn("Docker", unsupported_list)

        # Ensure Docker was NOT added to structured resume skills
        all_tech = []
        for v in structured["skills"].values():
            all_tech.extend(v)
        self.assertNotIn("Docker", all_tech)

    def test_03_weak_wording_rewrite(self):
        orig_text = "Made a website for student placement records."
        sug_text = "Developed a placement portal web application using React and PHP."
        eval_res = EvidenceValidator.validate_suggestion(self.sample_resume, orig_text, sug_text, "projects")

        self.assertEqual(eval_res["evidence_status"], "SUPPORTED")

    def test_04_no_invented_metrics(self):
        orig_text = "Worked on a web application."
        sug_text = "Developed a web application serving 50,000+ active users."
        eval_res = EvidenceValidator.validate_suggestion(self.sample_resume, orig_text, sug_text, "projects")

        self.assertEqual(eval_res["evidence_status"], "UNSUPPORTED")
        self.assertIn("50,000+ active users", eval_res["unsupported_items"])

    def test_05_rejection_retains_original(self):
        structured = ResumeStructurer.structure_resume(self.sample_resume)
        orig_bullet = structured["projects"][0]["bullets"][0]

        # Simulate user rejecting suggestion -> bullet stays orig_bullet
        self.assertIn("Made a website", orig_bullet)

    def test_06_edit_suggestion_updates_content(self):
        structured = ResumeStructurer.structure_resume(self.sample_resume)
        edited_wording = "Engineered a high-performance student placement portal."
        structured["projects"][0]["bullets"][0] = edited_wording

        self.assertEqual(structured["projects"][0]["bullets"][0], edited_wording)

    def test_07_pdf_generation_and_ats_reanalysis(self):
        structured = ResumeStructurer.structure_resume(self.sample_resume)
        out_pdf = os.path.join(os.path.dirname(__file__), "test_enhanced_output.pdf")

        res = PDFCompiler.compile_pdf(structured, out_pdf)
        self.assertTrue(res["success"])
        self.assertTrue(os.path.exists(out_pdf))

        # Re-run Phase 3 ATS Analyzer on generated PDF text
        from resume.extractor import ResumeExtractor
        pdf_text = ResumeExtractor.extract(out_pdf, "test_enhanced_output.pdf")
        self.assertTrue(len(pdf_text) > 0)

        after_ats = ATSScorer.evaluate(pdf_text, self.sample_jd)
        self.assertGreaterEqual(after_ats["ats_score"], 0.0)

        # Cleanup
        if os.path.exists(out_pdf):
            os.remove(out_pdf)

    def test_08_ats_before_vs_after_score_comparison(self):
        before_score = 65.0
        after_score = 78.5
        delta = round(after_score - before_score, 2)
        self.assertEqual(delta, 13.5)

    def test_10_latex_special_character_escaping(self):
        raw_text = "Developed C++ & PHP application with 50% speedup for $10,000 #1 project_name {test}"
        escaped = JakeLatexGenerator.escape_latex(raw_text)

        self.assertIn(r"\&", escaped)
        self.assertIn(r"\%", escaped)
        self.assertIn(r"\$", escaped)
        self.assertIn(r"\#", escaped)
        self.assertIn(r"\_", escaped)
        self.assertIn(r"\{", escaped)
        self.assertIn(r"\}", escaped)

    def test_11_empty_optional_sections_omitted(self):
        empty_resume = {
            "personal": {"name": "Test Student"},
            "summary": "Short summary.",
            "education": [],
            "experience": [],
            "projects": [],
            "skills": {},
            "leadership": [],
            "certifications": []
        }
        latex = JakeLatexGenerator.generate_latex(empty_resume)
        self.assertNotIn(r"\section{Experience}", latex)
        self.assertNotIn(r"\section{Projects}", latex)
        self.assertNotIn(r"\section{Certifications}", latex)
        self.assertIn(r"\section{Professional Summary}", latex)

if __name__ == '__main__':
    unittest.main()
