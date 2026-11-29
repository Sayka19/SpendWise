"""Category prediction for the web app.

CLI mode : reads ONE expense description from stdin (UTF-8), prints one JSON line.
Library  : server.py imports load() and predict() so the model stays in memory.

Result: {"ok": true, "category": "Food", "confidence": 0.81, "suggest": true,
         "top": [["Food", 0.81], ["Others", 0.07], ...], "model_version": "..."}
`suggest` is false when the confidence is below the threshold chosen during training.
"""
import json
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
_model = None
_info = None


def load():
    global _model, _info
    import joblib
    _model = joblib.load(HERE / 'models' / 'category_model.joblib')
    _info = json.loads((HERE / 'models' / 'model_info.json').read_text(encoding='utf-8'))


def predict(text):
    text = (text or '').strip()[:255]
    if not text:
        return {'ok': False, 'error': 'empty'}
    try:
        if _model is None:
            load()
        proba = _model.predict_proba([text])[0]
        order = proba.argsort()[::-1]
        top = [[str(_model.classes_[i]), round(float(proba[i]), 4)] for i in order[:3]]
        return {
            'ok': True,
            'category': top[0][0],
            'confidence': top[0][1],
            'suggest': top[0][1] >= float(_info.get('min_confidence', 0.5)),
            'top': top,
            'model_version': _info.get('model_version', ''),
        }
    except Exception as exc:  # model missing, corrupt, wrong sklearn version ...
        return {'ok': False, 'error': type(exc).__name__}


def main():
    try:
        sys.stdin.reconfigure(encoding='utf-8')
    except Exception:
        pass
    print(json.dumps(predict(sys.stdin.read())))


if __name__ == '__main__':
    main()
