"""Train the expense-category classifier.

Data: ml/datasets/expense_categories.csv (synthetic, grouped by item) plus
ml/datasets/extra_items.csv (hand-written item list, expanded with phrase templates).

Evaluation is GROUP-based: every phrasing of an item stays on one side of the
split, so the test set measures how well the model handles items it has never
seen. The numbers are from synthetic data and are NOT real-world accuracy.
"""
from pathlib import Path
import json
from datetime import datetime

import numpy as np
import pandas as pd
import joblib
from sklearn.base import clone
from sklearn.calibration import CalibratedClassifierCV
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import accuracy_score, classification_report, f1_score
from sklearn.model_selection import GroupKFold, train_test_split
from sklearn.naive_bayes import ComplementNB
from sklearn.pipeline import FeatureUnion, Pipeline
from sklearn.svm import LinearSVC

ROOT = Path(__file__).resolve().parents[1]
import sys; sys.path.insert(0, str(ROOT))
from model_integrity import write_info   # records the model file's SHA-256 in model_info.json
SEED = 42
TEMPLATES = ['{}', '{} today', 'Paid for {}', 'Cost of {}', 'Spent money on {}', 'Monthly spending on {}']


def load_data():
    base = pd.read_csv(ROOT / 'datasets' / 'expense_categories.csv').dropna().drop_duplicates('description')
    extra = pd.read_csv(ROOT / 'datasets' / 'extra_items.csv').dropna().drop_duplicates('item')
    rows = []
    for i, r in enumerate(extra.itertuples(index=False)):
        for t in TEMPLATES:
            rows.append({'description': t.format(r.item), 'category': r.category, 'group_id': f'{r.category}_x{i:03d}'})
    df = pd.concat([base, pd.DataFrame(rows)], ignore_index=True).drop_duplicates('description')
    return df


def features():
    return FeatureUnion([
        ('word', TfidfVectorizer(ngram_range=(1, 2), sublinear_tf=True)),
        ('char', TfidfVectorizer(analyzer='char_wb', ngram_range=(2, 5), sublinear_tf=True)),
    ])


def candidates():
    return {
        'LogisticRegression': LogisticRegression(max_iter=3000, C=8, class_weight='balanced'),
        'LinearSVM (calibrated)': CalibratedClassifierCV(LinearSVC(C=0.8, class_weight='balanced'), cv=3),
        'ComplementNB': ComplementNB(alpha=0.3),
    }


def make_model(clf):
    return Pipeline([('features', features()), ('classifier', clf)])


def main():
    df = load_data()
    groups = df[['group_id', 'category']].drop_duplicates()
    train_groups, test_groups = train_test_split(groups, test_size=0.25, random_state=SEED, stratify=groups.category)
    train = df[df.group_id.isin(train_groups.group_id)]
    test = df[df.group_id.isin(test_groups.group_id)]
    assert not set(train.group_id) & set(test.group_id)
    print(f'Items: {len(groups)} | train rows {len(train)} | test rows {len(test)}')

    # 1) choose the algorithm with group-aware cross-validation on the TRAIN part only
    cv_scores = {}
    for name, clf in candidates().items():
        scores = []
        for tr_idx, va_idx in GroupKFold(n_splits=5).split(train.description, train.category, train.group_id):
            m = make_model(clone(clf)).fit(train.description.iloc[tr_idx], train.category.iloc[tr_idx])
            scores.append(f1_score(train.category.iloc[va_idx], m.predict(train.description.iloc[va_idx]), average='macro'))
        cv_scores[name] = float(np.mean(scores))
        print(f'  CV macro-F1  {name:26s} {cv_scores[name]:.3f}')
    best = max(cv_scores, key=cv_scores.get)
    print('Selected:', best)

    # 2) honest held-out evaluation of the selected algorithm
    held = make_model(clone(candidates()[best])).fit(train.description, train.category)
    proba = held.predict_proba(test.description)
    pred = held.classes_[proba.argmax(axis=1)]
    conf = proba.max(axis=1)
    accuracy = accuracy_score(test.category, pred)
    macro_f1 = f1_score(test.category, pred, average='macro')
    print(classification_report(test.category, pred, zero_division=0))
    print(f'Held-out accuracy {accuracy:.3f} | macro-F1 {macro_f1:.3f}')

    # 3) confidence threshold: lowest value at which accepted suggestions are >= 75% correct
    min_conf, coverage, accepted_acc = 0.60, 0.0, 0.0
    for t in np.arange(0.25, 0.91, 0.01):
        keep = conf >= t
        if keep.sum() < 20:
            break
        acc = float((pred[keep] == test.category.values[keep]).mean())
        if acc >= 0.75:
            min_conf, coverage, accepted_acc = float(round(t, 2)), float(keep.mean()), acc
            break
    print(f'Suggest only when confidence >= {min_conf} (covers {coverage:.0%} of held-out items, {accepted_acc:.0%} correct)')

    # 4) final model for the app: same algorithm, trained on ALL data
    final = make_model(clone(candidates()[best])).fit(df.description, df.category)
    version = datetime.now().strftime('%Y%m%d-%H%M')
    (ROOT / 'models').mkdir(exist_ok=True)
    joblib.dump(final, ROOT / 'models' / 'category_model.joblib')

    report = {
        'model_version': version,
        'algorithm': best,
        'cv_macro_f1': cv_scores,
        'items': int(len(groups)),
        'train_rows': int(len(train)),
        'test_rows': int(len(test)),
        'accuracy': float(accuracy),
        'macro_f1': float(macro_f1),
        'min_confidence': min_conf,
        'held_out_coverage_at_min_confidence': coverage,
        'held_out_accuracy_at_min_confidence': accepted_acc,
        'note': 'Synthetic, item-grouped hold-out. Not real-world accuracy. Deployed model is retrained on all data.',
        'report': classification_report(test.category, pred, output_dict=True, zero_division=0),
    }
    (ROOT / 'models' / 'evaluation.json').write_text(json.dumps(report, indent=2, ensure_ascii=False), encoding='utf-8')
    write_info(ROOT / 'models', {   # also records the SHA-256 of the model file (see ml/model_integrity.py)
        'model_version': version, 'algorithm': best, 'min_confidence': min_conf,
        'classes': list(final.classes_), 'trained_at': datetime.now().isoformat(timespec='seconds'),
    })
    print('Saved model', version)


if __name__ == '__main__':
    main()
