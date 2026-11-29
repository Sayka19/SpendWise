"""Controlled candidate retraining. No DB writes or automatic deployment."""
import argparse, json, os, re, subprocess
from datetime import datetime
from pathlib import Path
import joblib
import numpy as np
import pandas as pd
from train_category_v2 import dataset, split, fit, scores, norm, ROOT
from sklearn.metrics import classification_report

CLASSES = ['Bills','Education','Entertainment','Food','Health','Others','Shopping','Transport']
MIN_FEEDBACK = 30
THRESHOLD = .50
SQL = """SELECT JSON_OBJECT('description', e.description, 'category', c.name)
FROM ml_logs l JOIN expenses e ON l.expense_id=e.id AND l.user_id=e.user_id
JOIN categories c ON e.category_id=c.id
WHERE c.user_id IS NULL AND c.type='expense' AND c.status='active'
AND l.final_category=c.name AND l.expense_id IS NOT NULL
AND c.name IN ('Bills','Education','Entertainment','Food','Health','Others','Shopping','Transport')"""

def fetch(args):
    cmd = [args.mysql, '--default-character-set=utf8mb4', '--batch', '--raw', '--skip-column-names', '-u', args.user]
    if args.password: cmd += ['-p']
    cmd += ['-h','127.0.0.1','-P',str(args.port),'spendwise','-e',SQL]
    result = subprocess.run(cmd, stdout=subprocess.PIPE, check=True)
    return [json.loads(line) for line in result.stdout.decode('utf-8').splitlines() if line.strip()]

def demo():
    examples = {'Shopping':['linen tunic alterations','handloom blouse purchase','canvas tote purchase','cotton scarf purchase','ceramic dinnerware purchase','leather wallet purchase'], 'Others':['community relief contribution','animal shelter contribution','neighborhood fundraiser contribution','charitable winter blanket contribution','orphanage donation','community welfare donation'], 'Transport':['shared auto commute charge','campus shuttle charge','intercity coach fare','local ferry crossing fare','cycle van fare','commuter rail pass'], 'Food':['lentil fritter breakfast','grilled hilsa meal','rice pudding dessert','fresh guava snack','chickpea salad lunch','steamed rice cake snack'], 'Entertainment':['theatre matinee admission','puppet show admission','comedy performance admission','music recital admission','arcade play tokens','film festival admission'], 'Bills':['apartment maintenance invoice','household utility invoice','broadband renewal charge','municipal water invoice','cooking gas refill charge','residential service charge']}
    return [dict(description=d,category=c) for c,ds in examples.items() for d in ds]

def clean(rows, base):
    known=set(base.description.map(norm)); labels={}; rejected=0
    for r in rows:
        raw=r.get('description',''); c=r.get('category','')
        if not isinstance(raw,str) or c not in CLASSES: rejected+=1; continue
        d=norm(raw)
        # Conservative screening, not a guarantee of anonymization.
        if len(d)<3 or len(d)>255 or d in known or re.search(r'\d|@|https?://|www\.',d): rejected+=1; continue
        labels.setdefault(d,set()).add(c)
    out=[dict(description=d,category=next(iter(cs)),group_id=f'feedback_{i}') for i,(d,cs) in enumerate(sorted(labels.items())) if len(cs)==1]
    return pd.DataFrame(out,columns=['description','category','group_id']), rejected

def metrics(model, df):
    pred,conf,acc,f1=scores(model,df); keep=conf>=THRESHOLD
    return dict(accuracy=acc,macro_f1=f1,coverage=float(keep.mean()),accepted_accuracy=float((pred[keep]==df.category.to_numpy()[keep]).mean()) if keep.any() else None)

def main():
    p=argparse.ArgumentParser(); p.add_argument('--demo',action='store_true'); p.add_argument('--mysql',default=r'C:\xampp\mysql\bin\mysql.exe'); p.add_argument('--user',default='root'); p.add_argument('--port',type=int,default=3306); p.add_argument('--password',action='store_true'); args=p.parse_args()
    if not args.demo:
        rows=fetch(args)
        print('Linked eligible records:',len(rows))
        if not rows: print('No eligible feedback. Retraining skipped.'); return
    else: rows=demo()
    base=dataset(); train,val,test=split(base)
    assert not (set(train.group_id)&set(val.group_id) or set(train.group_id)&set(test.group_id) or set(val.group_id)&set(test.group_id))
    feedback,rejected=clean(rows,base)
    print('Unique eligible new descriptions:',len(feedback),'of',len(rows),flush=True)
    if len(feedback)<MIN_FEEDBACK: print('Insufficient unique feedback; retraining skipped.'); return
    # Cap influence per category; no generated paraphrases of personal descriptions.
    feedback=feedback.groupby('category',group_keys=False).head(50)
    assert not set(feedback.description)&set(base.description)
    deployed=joblib.load(ROOT/'models'/'category_model.joblib')
    augmented=pd.concat([train,feedback],ignore_index=True)
    candidate=fit('LogisticRegression',augmented)
    old=metrics(deployed,val); new=metrics(candidate,val)
    print('Deployed validation:',json.dumps(old)); print('Candidate validation:',json.dumps(new))
    # Fixed conservative comparison; not independent evidence of real-world improvement.
    passed=(new['macro_f1']>old['macro_f1'] and new['accuracy']>=old['accuracy'] and new['accepted_accuracy'] is not None and old['accepted_accuracy'] is not None and new['accepted_accuracy']>=old['accepted_accuracy'] and new['coverage']>=old['coverage']-.05)
    print('Validation gate:', 'PASS' if passed else 'NOT PASSED')
    if args.demo: print('Demo complete. No model or feedback saved.'); return
    if not passed: print('Candidate rejected; deployed model unchanged.'); return
    # Real descriptions can leave traces in fitted vocabulary. Keep artifacts outside web root.
    out=Path.home()/'SpendWise_private_candidates'/datetime.now().strftime('feedback-%Y%m%d-%H%M%S-%f'); out.mkdir(parents=True,exist_ok=False)
    joblib.dump(candidate,out/'category_model.joblib')
    (out/'validation_review.json').write_text(json.dumps({'deployed':old,'candidate':new,'feedback_rows':len(feedback),'threshold':THRESHOLD,'note':'Validation comparison only; previous synthetic holdout has already been examined. Independent evaluation and privacy review required before deployment.'},indent=2),encoding='utf-8')
    print('Private candidate saved:',out); print('Manual privacy review and independent evaluation required; no deployment performed.')

if __name__=='__main__': main()
