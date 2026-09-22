import sys
import os
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'ai-service'))
from resume.extractor import ResumeExtractor
from resume.structurer import ResumeStructurer

path = os.path.join(os.path.dirname(__file__), '..', 'uploads', 'resumes', 'f724bb98f2d1245d54438abd3afcb98a.docx')
text = ResumeExtractor.extract(path, 'test.docx')
print('extract len', len(text))
print('--- preview ---')
print(text[:1200])
print('--- structured ---')
sr = ResumeStructurer.structure_resume(text)
print('name:', sr['personal']['name'])
print('summary len:', len(sr.get('summary', '')))
print('experience:', len(sr.get('experience', [])))
print('projects:', len(sr.get('projects', [])))
print('education:', len(sr.get('education', [])))
if sr.get('experience'):
    print('exp0:', sr['experience'][0])
