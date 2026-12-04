import os
import sys
import json
import re
from http.server import ThreadingHTTPServer, BaseHTTPRequestHandler
from urllib.parse import urlparse

# Add current directory to path
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

from resume.extractor import ResumeExtractor
from resume.ats_scorer import ATSScorer
from resume.structurer import ResumeStructurer
from resume.enhancer import AIEnhancer
from resume.evidence_validator import EvidenceValidator
from resume.latex_generator import JakeLatexGenerator
from resume.pdf_compiler import PDFCompiler

PORT = 5000
BASE_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

def resolve_path(p):
    """
    Translates paths passed by Docker container ('/var/www/html/...')
    or host paths to the actual filesystem path on this machine.
    """
    if not p:
        return p
    p_str = str(p).strip()
    p_norm = p_str.replace('\\', '/')

    # 1. Translate Docker container path '/var/www/html/' -> project root
    docker_prefix = '/var/www/html/'
    if p_norm.startswith(docker_prefix):
        rel = p_norm[len(docker_prefix):]
        return os.path.normpath(os.path.join(BASE_DIR, rel))

    # 2. Check if already exists as-is
    if os.path.exists(p_str):
        return os.path.normpath(p_str)

    # 3. Translate any path containing placement-portal/
    portal_token = 'placement-portal/'
    if portal_token in p_norm:
        rel = p_norm.split(portal_token, 1)[1]
        return os.path.normpath(os.path.join(BASE_DIR, rel))

    # 4. If relative path, join with BASE_DIR
    if not os.path.isabs(p_str):
        return os.path.normpath(os.path.join(BASE_DIR, p_str))

    return os.path.normpath(p_str)

class AIServiceRequestHandler(BaseHTTPRequestHandler):
    """HTTP Request Handler for CollegeConnect Python AI Engine (Phase 3 & Phase 4)."""

    def _send_json_response(self, status_code, data):
        self.send_response(status_code)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Access-Control-Allow-Origin', '*')
        self.end_headers()
        response_bytes = json.dumps(data).encode('utf-8')
        self.wfile.write(response_bytes)

    def do_OPTIONS(self):
        self.send_response(200)
        self.send_header('Access-Control-Allow-Origin', '*')
        self.send_header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
        self.send_header('Access-Control-Allow-Headers', 'Content-Type')
        self.end_headers()

    def do_GET(self):
        parsed_url = urlparse(self.path)
        if parsed_url.path == '/health':
            self._send_json_response(200, {
                "status": "ok",
                "service": "CollegeConnect Python AI ATS & CV Enhancement Engine",
                "engine": "Python Standard Library HTTP Engine"
            })
        else:
            self._send_json_response(404, {"error": "Endpoint not found"})

    def do_POST(self):
        parsed_url = urlparse(self.path)
        content_length = int(self.headers.get('Content-Length', 0))
        body_bytes = self.rfile.read(content_length) if content_length > 0 else b""

        try:
            if parsed_url.path == '/extract':
                self._handle_extract(body_bytes)
            elif parsed_url.path == '/analyze':
                self._handle_analyze(body_bytes)
            elif parsed_url.path == '/structure-resume':
                self._handle_structure_resume(body_bytes)
            elif parsed_url.path == '/generate-suggestions':
                self._handle_generate_suggestions(body_bytes)
            elif parsed_url.path == '/compile-cv':
                self._handle_compile_cv(body_bytes)
            elif parsed_url.path == '/reanalyze-cv':
                self._handle_reanalyze_cv(body_bytes)
            else:
                self._send_json_response(404, {"error": "Endpoint not found"})
        except Exception as e:
            self._send_json_response(500, {"error": str(e), "engine_used": "Python AI Service"})

    def _handle_extract(self, body_bytes):
        extracted_text = ""
        filename = "resume.pdf"

        content_type = self.headers.get('Content-Type', '')
        if 'multipart/form-data' in content_type:
            filename, file_bytes = self._parse_multipart_file(body_bytes, content_type)
            if file_bytes:
                extracted_text = ResumeExtractor.extract(file_bytes, filename)
        else:
            try:
                data = json.loads(body_bytes.decode('utf-8')) if body_bytes else {}
                file_path = resolve_path(data.get('file_path'))
                if file_path and os.path.exists(file_path):
                    filename = os.path.basename(file_path)
                    extracted_text = ResumeExtractor.extract(file_path, filename)
            except Exception:
                pass

        if not extracted_text:
            self._send_json_response(400, {"error": "Could not extract text from provided source"})
            return

        self._send_json_response(200, {
            "status": "success",
            "filename": filename,
            "extracted_text": extracted_text
        })

    def _handle_analyze(self, body_bytes):
        resume_text = ""
        jd_text = ""
        jd_title = "Target Role"

        content_type = self.headers.get('Content-Type', '')

        if 'multipart/form-data' in content_type:
            filename, file_bytes = self._parse_multipart_file(body_bytes, content_type)
            if file_bytes:
                resume_text = ResumeExtractor.extract(file_bytes, filename)
            jd_text = self._parse_multipart_field(body_bytes, content_type, 'jd_text')
            jd_title = self._parse_multipart_field(body_bytes, content_type, 'jd_title') or "Target Role"
        else:
            try:
                data = json.loads(body_bytes.decode('utf-8')) if body_bytes else {}
                resume_text = data.get('resume_text', '')
                jd_text = data.get('jd_text', '')
                jd_title = data.get('title', 'Target Role')

                file_path = resolve_path(data.get('file_path'))
                if not resume_text and file_path and os.path.exists(file_path):
                    filename = os.path.basename(file_path)
                    resume_text = ResumeExtractor.extract(file_path, filename)
            except Exception:
                pass

        if not resume_text or not resume_text.strip():
            self._send_json_response(400, {"error": "Resume text could not be extracted or is empty."})
            return

        if not jd_text or not jd_text.strip():
            self._send_json_response(400, {"error": "Job Description text is required."})
            return

        analysis = ATSScorer.evaluate(resume_text, jd_text)
        analysis["status"] = "success"
        analysis["engine_used"] = "Python Flask AI Service"
        analysis["extracted_text"] = resume_text

        self._send_json_response(200, analysis)

    def _handle_structure_resume(self, body_bytes):
        data = json.loads(body_bytes.decode('utf-8')) if body_bytes else {}
        raw_text = data.get('resume_text', '')
        if not raw_text and data.get('file_path'):
            fp = resolve_path(data.get('file_path'))
            if fp and os.path.exists(fp):
                raw_text = ResumeExtractor.extract(fp, os.path.basename(fp))

        if not raw_text:
            self._send_json_response(400, {"error": "resume_text is required"})
            return

        structured = ResumeStructurer.structure_resume(raw_text)
        self._send_json_response(200, {"status": "success", "structured_resume": structured})

    def _debug_log(self, location, message, data=None, hypothesis_id='A'):
        # #region agent log
        try:
            import time
            log_path = os.path.join(os.path.dirname(os.path.dirname(__file__)), 'debug-2f46e0.log')
            entry = {
                'sessionId': '2f46e0',
                'runId': 'pre-fix',
                'hypothesisId': hypothesis_id,
                'location': location,
                'message': message,
                'data': data or {},
                'timestamp': int(time.time() * 1000)
            }
            with open(log_path, 'a', encoding='utf-8') as f:
                f.write(json.dumps(entry) + '\n')
        except Exception:
            pass
        # #endregion

    def _handle_generate_suggestions(self, body_bytes):
        data = json.loads(body_bytes.decode('utf-8')) if body_bytes else {}
        raw_text = data.get('resume_text', '')
        jd_text = data.get('jd_text', '')

        self._debug_log('app.py:generate_suggestions', 'Route entered', {
            'payload_keys': list(data.keys()),
            'resume_len': len(raw_text or ''),
            'jd_len': len(jd_text or '')
        }, 'A')

        if not raw_text or not jd_text:
            self._send_json_response(400, {"error": "resume_text and jd_text are required"})
            return

        structured = ResumeStructurer.structure_resume(raw_text)
        ats_analysis = ATSScorer.evaluate(raw_text, jd_text)
        enhancements = AIEnhancer.generate_enhancements(structured, raw_text, ats_analysis)

        self._debug_log('app.py:generate_suggestions', 'Generation complete', {
            'suggestions': len(enhancements.get('suggestions', [])),
            'unsupported': len(enhancements.get('unsupported_skills', [])),
            'experience_items': len(structured.get('experience', [])),
            'project_items': len(structured.get('projects', []))
        }, 'B')

        self._send_json_response(200, {
            "status": "success",
            "structured_resume": structured,
            "ats_analysis": ats_analysis,
            "suggestions": enhancements["suggestions"],
            "unsupported_skills": enhancements["unsupported_skills"]
        })

    def _handle_compile_cv(self, body_bytes):
        data = json.loads(body_bytes.decode('utf-8')) if body_bytes else {}
        structured_resume = data.get('structured_resume')
        output_path = resolve_path(data.get('output_path'))

        if not structured_resume or not output_path:
            self._send_json_response(400, {"error": "structured_resume and output_path are required"})
            return

        out_dir = os.path.dirname(output_path)
        if out_dir and not os.path.exists(out_dir):
            os.makedirs(out_dir, exist_ok=True)

        res = PDFCompiler.compile_pdf(structured_resume, output_path)
        self._send_json_response(200, res)

    def _handle_reanalyze_cv(self, body_bytes):
        data = json.loads(body_bytes.decode('utf-8')) if body_bytes else {}
        pdf_path = resolve_path(data.get('pdf_path'))
        jd_text = data.get('jd_text')

        if not pdf_path or not os.path.exists(pdf_path) or not jd_text:
            self._send_json_response(400, {"error": "Valid pdf_path and jd_text are required"})
            return

        enhanced_text = ResumeExtractor.extract(pdf_path, os.path.basename(pdf_path))
        if not enhanced_text:
            self._send_json_response(400, {"error": "Could not extract text from generated PDF"})
            return

        # Re-run the EXACT Phase 3 ATSScorer engine
        after_ats = ATSScorer.evaluate(enhanced_text, jd_text)
        after_ats["extracted_text"] = enhanced_text

        self._send_json_response(200, {
            "status": "success",
            "after_ats": after_ats
        })

    def _parse_multipart_file(self, body_bytes, content_type):
        match = re.search(r'boundary=([^;]+)', content_type)
        if not match:
            return "resume.pdf", None
        boundary = match.group(1).strip('"').encode('ascii')

        parts = body_bytes.split(b'--' + boundary)
        for part in parts:
            if b'filename="' in part:
                header_end = part.find(b'\r\n\r\n')
                if header_end != -1:
                    headers = part[:header_end].decode('latin-1', errors='ignore')
                    fn_match = re.search(r'filename="([^"]+)"', headers)
                    filename = fn_match.group(1) if fn_match else "resume.pdf"
                    file_bytes = part[header_end + 4:].rstrip(b'\r\n')
                    return filename, file_bytes
        return "resume.pdf", None

    def _parse_multipart_field(self, body_bytes, content_type, field_name):
        match = re.search(r'boundary=([^;]+)', content_type)
        if not match:
            return ""
        boundary = match.group(1).strip('"').encode('ascii')

        parts = body_bytes.split(b'--' + boundary)
        search_pattern = f'name="{field_name}"'.encode('ascii')
        for part in parts:
            if search_pattern in part and b'filename="' not in part:
                header_end = part.find(b'\r\n\r\n')
                if header_end != -1:
                    value = part[header_end + 4:].rstrip(b'\r\n').decode('utf-8', errors='ignore')
                    return value.strip()
        return ""

def run_server():
    server_address = ('127.0.0.1', PORT)
    httpd = ThreadingHTTPServer(server_address, AIServiceRequestHandler)
    print(f"Starting CollegeConnect Python AI Service on http://127.0.0.1:{PORT}...")
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        pass
    httpd.server_close()

if __name__ == '__main__':
    run_server()
