# CollegeConnect — AI-Powered Placement Portal

CollegeConnect is a full-stack campus placement preparation and experience-sharing portal built with **PHP**, **MySQL/MariaDB**, **Bootstrap 5**, **JavaScript**, and a companion **Python AI & NLP microservice**.

It brings together verified placement experiences from students and community contributors, company-level hiring insights, deterministic ATS resume scoring, evidence-validated CV enhancement with 1-page PDF generation, and proctored mock assessments.

---

## Core Modules & Features

### 1. Placement Experiences & Community Submissions
- **Unified Placement Feed** (`index.php`, `experiences.php`, `view_experience.php`): Browse real interview experiences with hiring rounds, roles, packages (LPA), likes, and comments.
- **Submission Support** (`add_experience.php`, `backend/add_experience.php`): Logged-in seniors and students can publish round-by-round experiences (`submission_source = 'portal'`).
- **Google Forms Community Import** (`cli/import_experiences.php`): Transactional, idempotent CLI importer (`--dry-run` by default, `--execute` to commit) for importing external placement experiences with `user_id = NULL`, `submission_source = 'google_forms'`, duplicate detection, and verified package extraction.

### 2. Company Insights & Campus Hiring Partners
- **Featured Hiring Partners Showcase** (`index.php`, `includes/company_helper.php`): Responsive card grid of 22 campus drive recruiters and corporate partners with local company logos (`images/companies/`) and live experience counters.
- **Company Insights Directory** (`companies.php`): Searchable and filterable insights grouped by company, year (`academic_year` / `placement_year`), and submission source (`All sources`, `Student / Senior login`, `Community submission`), showing student counts and package ranges.
- **Company Detail View** (`company.php`): Aggregated interview stories and direct contribution CTAs per company.

### 3. AI Resume ATS Analyzer (`ai-resume.php`)
- **Deterministic 5-Part Weighted Scoring Engine** (`ai-service/resume/ats_scorer.py`):
  - **Technical Skill Match (50%)**: Taxonomy-driven multi-word longest-match + alias normalization (`ai-service/resume/skill_extractor.py`).
  - **JD Semantic Similarity (20%)**: TF-IDF N-gram (1,2) cosine similarity via `scikit-learn` with a pure-Python fallback (`ai-service/resume/matcher.py`).
  - **Important Keyword / Phrase Match (15%)**: Domain phrase matching with prose-stopword filtering.
  - **Resume Structure Health (10%)**: Section completeness checks (`Contact`, `Education`, `Skills`, `Experience/Projects`, `Summary/Certifications`).
  - **Role Alignment & Impact (5%)**: Quantifiable metrics and engineering action-verb scoring.
- **Resilient Execution** (`backend/resume/analyze_resume.php`, `backend/resume/upload_resume.php`): Supports PDF and DOCX uploads with Python extraction and a native PHP fallback scorer if the Python AI service is unreachable.

### 4. AI CV Enhancer & 1-Page PDF Generator (`cv-enhancer.php`)
- **Resume Structuring & Evidence Validation** (`ai-service/resume/structurer.py`, `ai-service/resume/evidence_validator.py`, `ai-service/resume/enhancer.py`): Generates tailored enhancement suggestions without fabricating unsupported skills.
- **Jake's Resume 1-Page PDF Compiler** (`ai-service/resume/latex_generator.py`, `ai-service/resume/pdf_compiler.py`): Compiles clean LaTeX/ReportLab 1-page resumes and runs an automatic Before vs. After ATS score re-analysis (`/reanalyze-cv`).

### 5. Proctored Mock Assessments & Performance Analytics (`mock-tests.php`, `performance.php`)
- **Pre-Test Readiness Gating** (`assessment/take-test.php`, `assessment/proctoring.js`): Enforces secure context, visibility API, and fullscreen activation before starting, plus optional webcam (`CameraManager`) and screen-sharing (`ScreenShareManager`) consent checks.
- **Runtime Enforcement & Anti-Cheating** (`assessment/proctoring.js`): Detects focus loss and fullscreen exit with modal recovery lockouts, floating PiP camera preview, and blocks context menu, clipboard copy/cut/paste, select-all, print, save, and refresh shortcuts.
- **Audit Logging & Analytics** (`backend/assessment/log_proctoring_event.php`, `backend/assessment/get_performance.php`, `assessment/test-results.php`): Validates and persists proctoring events, server-scored test attempts, and category performance metrics.

---

## Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Frontend** | HTML5, CSS3 (`css/style.css`, `assessment/assessment.css`), Bootstrap 5, Vanilla JavaScript |
| **Backend** | PHP (mysqli prepared statements, session-based authentication) |
| **Database** | MySQL / MariaDB (`placement_portal`) |
| **AI / NLP Microservice** | Python 3 (`http.server.ThreadingHTTPServer` on `127.0.0.1:5000`), `pypdf`, `python-docx`, `scikit-learn`, `nltk`, `reportlab` |
| **Web Server / Local Stack** | Apache + MySQL via XAMPP (Windows) or Apache/MariaDB + `systemd` (Linux) |

---

## Project Structure

```text
placement-portal/
├── index.php                       # Homepage, featured hiring partners & placement feed
├── experiences.php                 # Full placement experiences directory
├── view_experience.php             # Detailed experience view with likes & comments
├── add_experience.php              # Share placement experience form
├── companies.php                   # Company insights directory & filters
├── company.php                     # Company-specific experience feed
├── ai-resume.php                   # AI Resume ATS Analyzer UI
├── cv-enhancer.php                 # AI CV Enhancer & before/after ATS comparison UI
├── mock-tests.php                  # Mock test catalog
├── performance.php                 # Student assessment analytics dashboard
├── profile.php                     # User profile, saved resumes & history
├── login.php / signup.php          # Authentication pages
├── assessment/
│   ├── take-test.php               # Proctored exam runner & readiness overlay
│   ├── test-results.php            # Assessment score & breakdown view
│   ├── proctoring.js               # CameraManager, ScreenShareManager & ProctoringEngine
│   └── assessment.css              # Assessment & proctoring UI styles
├── ai-service/
│   ├── app.py                      # Python AI HTTP service (port 5000)
│   ├── requirements.txt            # Python dependencies
│   ├── start_service.bat           # Windows helper to launch AI service
│   └── resume/                     # ATS scorer, skill extractor, structurer, enhancer & PDF compiler
├── backend/
│   ├── config.php                  # Database connection (`placement_portal`)
│   ├── add_experience.php          # Portal experience submission handler
│   ├── add_comment.php / like.php  # Engagement endpoints
│   ├── login.php / signup.php / logout.php
│   ├── assessment/                 # Mock test, performance & proctoring event APIs
│   ├── cv/                         # CV suggestion, compile, preview & download APIs
│   └── resume/                     # Resume upload & ATS analysis APIs
├── cli/
│   └── import_experiences.php      # Google Forms CSV import CLI script
├── database/
│   └── migrations/                 # Sequential SQL migrations (001–004 + rollback)
├── docs/reports/                   # Technical & verification reports
├── images/companies/               # Company logos for featured partner & insight cards
├── includes/
│   ├── header.php / footer.php     # Shared navigation & layout
│   └── company_helper.php          # Company logo resolver
├── start_portal.bat / .sh          # Unified service startup scripts
├── stop_portal.bat / .sh           # Unified service shutdown scripts
└── systemd/placement-ai.service    # Systemd unit template for the Python AI service
```

---

## Setup & Installation

### 1. Prerequisites
- **XAMPP** (Apache + MySQL/MariaDB + PHP 8+) or equivalent LAMP/WAMP stack
- **Python 3.10+**
- *(Optional)* `pdflatex` in system `PATH` for native LaTeX compilation (falls back automatically to ReportLab PDF compilation if unavailable)

### 2. Clone & Place in Web Root
```bash
git clone https://github.com/whoisaman752/AI-Placement-Portal.git placement-portal
cd placement-portal
```
On Windows XAMPP, place the directory at `C:\xampp\htdocs\placement-portal`.

### 3. Database Configuration & Migrations
1. Start **MySQL / MariaDB** and create the `placement_portal` database.
2. Verify connection settings in `backend/config.php` (defaults: `host = 127.0.0.1`, `user = root`, `password = ""`, `database = placement_portal`).
3. Apply the SQL migrations in `database/migrations/` in order:
   - `001_create_cv_enhancer_tables.sql`
   - `002_create_assessment_tables.sql`
   - `003_seed_assessment_demo_data.sql`
   - `004_add_submission_source_to_experiences.sql`

### 4. Python AI Service Setup
Install the Python dependencies required by `ai-service/`:
```bash
pip install -r ai-service/requirements.txt
pip install reportlab
```

Start the AI service (listens on `http://127.0.0.1:5000`):
```bash
python ai-service/app.py
```

### 5. Unified Startup Scripts
- **Windows**: Run `start_portal.bat` (checks MySQL on `3306`, Apache on `80`, and Python AI Engine on `5000`), and `stop_portal.bat` to stop the AI engine.
- **Linux/macOS**: Run `./start_portal.sh` and `./stop_portal.sh`.

Open the application in your browser at:
```text
http://localhost/placement-portal/
```

---

## Python AI Service Endpoints (`http://127.0.0.1:5000`)

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/health` | Service health check |
| `POST` | `/extract` | Extract raw text from PDF or DOCX resumes |
| `POST` | `/analyze` | Compute 5-part ATS score, skill gaps, and suggestions |
| `POST` | `/structure-resume` | Parse raw resume text into structured JSON sections |
| `POST` | `/generate-suggestions` | Generate evidence-checked CV improvements |
| `POST` | `/compile-cv` | Compile structured resume into a 1-page PDF |
| `POST` | `/reanalyze-cv` | Re-run ATS evaluation on the compiled PDF |

---

## Community Experience CLI Import

To preview or import external placement experiences from a CSV (`user_id,placement_year,company,role,rounds,experience`):

```bash
# Dry-run preview (default, no DB changes)
php cli/import_experiences.php --csv=/path/to/experiences_import.csv

# Execute transactional import
php cli/import_experiences.php --csv=/path/to/experiences_import.csv --execute
```

---

## Verification & Documentation
- Phase 4 automated unit test suite:
  ```bash
  python scratch/test_phase4.py
  ```
- Technical & verification reports are available in:
  - `docs/reports/ai-cv-enhancer-ats-optimization-report.md`
  - `docs/reports/phase-6-stage-6.6.5-verification-report.md`
