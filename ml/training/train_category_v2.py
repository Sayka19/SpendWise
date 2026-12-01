"""Train a candidate only; never overwrite the currently deployed model."""
from pathlib import Path
from datetime import datetime
import json, re, unicodedata
import numpy as np
import pandas as pd
import joblib
from sklearn.calibration import CalibratedClassifierCV
from sklearn.ensemble import RandomForestClassifier
from sklearn.model_selection import train_test_split, StratifiedGroupKFold
from sklearn.metrics import accuracy_score, f1_score, classification_report
from sklearn.svm import LinearSVC
from train_category import load_data, make_model, candidates
ROOT = Path(__file__).resolve().parents[1]
import sys; sys.path.insert(0, str(ROOT))
from model_integrity import write_info   # records the model file's SHA-256 in model_info.json
SEED = 42

def norm(s):
    return re.sub(r'\s+', ' ', unicodedata.normalize('NFKC', str(s)).casefold()).strip()

def dataset():
    df = load_data()
    rows = []
    for line in (ROOT/'datasets'/'new_items.txt').read_text(encoding='utf-8').splitlines():
        cat, items = line.split('|', 1)
        for i, item in enumerate(items.split(';')):
            for alias in item.split('~'):
                for template in ['{}', 'paid for {}', 'spent on {}', '{} today', 'bought {}']:
                    rows.append(dict(description=template.format(alias),category=cat,group_id=f'v2_{cat}_{i}'))
    df = pd.concat([df, pd.DataFrame(rows)], ignore_index=True)
    df['description'] = df.description.map(norm)
    # Link groups with exact duplicate descriptions to keep those groups on one side.
    parent = {g:g for g in df.group_id}
    def root(g):
        while parent[g]!=g:
            parent[g]=parent[parent[g]]; g=parent[g]
        return g
    bad = df.groupby('description').category.nunique(); bad = set(bad[bad>1].index)
    df = df[~df.description.isin(bad)].copy()
    for _, part in df.groupby('description'):
        gs = part.group_id.unique()
        for g in gs[1:]: parent[root(g)] = root(gs[0])
    df['group_id'] = df.group_id.map(root)
    return df.drop_duplicates('description').reset_index(drop=True)

def split(df):
    groups=df[['group_id','category']].drop_duplicates()
    a,b=train_test_split(groups,test_size=.20,stratify=groups.category,random_state=SEED)
    a,c=train_test_split(a,test_size=.25,stratify=a.category,random_state=SEED)
    return tuple(df[df.group_id.isin(g.group_id)].reset_index(drop=True) for g in (a,c,b))

def fit(name, df):
    if name=='LinearSVM (calibrated)':
        folds=list(StratifiedGroupKFold(n_splits=3,shuffle=True,random_state=SEED).split(df.description,df.category,df.group_id))
        model=CalibratedClassifierCV(make_model(LinearSVC(C=.8,class_weight='balanced')),cv=folds)
    elif name=='RandomForest':
        model=make_model(RandomForestClassifier(n_estimators=100,class_weight='balanced',random_state=SEED,n_jobs=2))
    else: model=make_model(candidates()[name])
    return model.fit(df.description,df.category)

def scores(model,df):
    p=model.predict_proba(df.description); pred=model.classes_[p.argmax(axis=1)]; conf=p.max(axis=1)
    return pred,conf,float(accuracy_score(df.category,pred)),float(f1_score(df.category,pred,average='macro'))

def main():
    df=dataset(); train,val,test=split(df)
    assert not set(train.group_id)&set(val.group_id) and not set(train.group_id)&set(test.group_id) and not set(val.group_id)&set(test.group_id)
    print('Rows:',len(df),'Groups:',df.group_id.nunique(),'Train/validation/test:',len(train),len(val),len(test),flush=True)
    results={}; models={}
    for name in [*candidates(),'RandomForest']:
        m=fit(name,train); models[name]=m
        _,_,acc,f1=scores(m,val); results[name]={'accuracy':acc,'macro_f1':f1}; print(name,results[name],flush=True)
    best=max(results,key=lambda n:results[n]['macro_f1']); model=models[best]
    pred,conf,_,_=scores(model,val)
    threshold=1.01
    for t in np.arange(.25,1.001,.01):
        keep=conf>=t
        if keep.sum()>=20 and (pred[keep]==val.category.to_numpy()[keep]).mean()>=.75:
            threshold=round(float(t),2); break
    pred,conf,acc,f1=scores(model,test); keep=conf>=threshold
    version='v2-'+datetime.now().strftime('%Y%m%d-%H%M%S')
    report={'model_version':version,'algorithm':best,'cv_macro_f1':{},'validation_results':results,'items':int(df.group_id.nunique()),'train_rows':len(train),'validation_rows':len(val),'test_rows':len(test),'accuracy':acc,'macro_f1':f1,'min_confidence':threshold,'held_out_coverage_at_min_confidence':float(keep.mean()),'held_out_accuracy_at_min_confidence':float((pred[keep]==test.category.to_numpy()[keep]).mean()) if keep.any() else 0.0,'note':'Synthetic data; exact duplicate groups linked, semantic overlap may remain. Validation selects model and threshold. Test untouched until final evaluation. Candidate is the evaluated train-only model.','report':classification_report(test.category,pred,output_dict=True,zero_division=0)}
    out=ROOT/'candidate_models'; out.mkdir(exist_ok=True)
    joblib.dump(model,out/'category_model.joblib')
    (out/'evaluation.json').write_text(json.dumps(report,indent=2),encoding='utf-8')
    write_info(out,{'model_version':version,'algorithm':best,'min_confidence':threshold,'classes':list(model.classes_),'trained_at':datetime.now().isoformat(timespec='seconds')})   # also records the model file's SHA-256
    print('Selected:',best,'Test accuracy:',acc,'Macro F1:',f1,'Threshold:',threshold,'Coverage:',keep.mean(),flush=True)
    print('Saved candidate only:',out,flush=True)
if __name__=='__main__': main()
