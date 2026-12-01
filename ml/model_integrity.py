"""Makes sure a saved model is exactly the file its model_info.json describes.

joblib files are pickles, and loading a pickle runs code. So the SHA-256 of category_model.joblib is stored in
model_info.json when the model is trained, and checked every time the model is loaded. A swapped, damaged or
half-copied model file (for example a candidate copied in without its matching model_info.json) is refused.

Honest limit: this catches mistakes and one-sided changes. Someone who can write both files in ml/models can still
replace both, so keep that folder writable only by the people who train models.
"""
import hashlib
import hmac
import io
import json
from pathlib import Path

MODEL_FILE = 'category_model.joblib'
INFO_FILE = 'model_info.json'


class IntegrityError(Exception):
    pass


def sha256_bytes(data):
    return hashlib.sha256(data).hexdigest()


def write_info(models_dir, info):
    """Write model_info.json for the model already saved in models_dir, including its hash."""
    models_dir = Path(models_dir)
    info = dict(info, sha256=sha256_bytes((models_dir / MODEL_FILE).read_bytes()))
    (models_dir / INFO_FILE).write_text(json.dumps(info, indent=2), encoding='utf-8')
    return info


def load_verified(models_dir):
    """Return (model, info). The hash is taken from the same bytes that are then loaded, so the file cannot be
    swapped between the check and the load."""
    import joblib
    models_dir = Path(models_dir)
    info = json.loads((models_dir / INFO_FILE).read_text(encoding='utf-8'))
    expected = info.get('sha256')
    if not isinstance(expected, str) or not expected:
        raise IntegrityError('model_info.json has no sha256; run: python ml/model_integrity.py stamp')
    data = (models_dir / MODEL_FILE).read_bytes()
    if not hmac.compare_digest(sha256_bytes(data), expected.lower()):
        raise IntegrityError('category_model.joblib does not match the sha256 in model_info.json')
    return joblib.load(io.BytesIO(data)), info


if __name__ == '__main__':
    # python ml/model_integrity.py stamp   -> add/refresh the hash of the model that is currently in ml/models
    import sys
    here = Path(__file__).resolve().parent / 'models'
    if sys.argv[1:] == ['stamp']:
        current = json.loads((here / INFO_FILE).read_text(encoding='utf-8'))
        current.pop('sha256', None)
        print('sha256:', write_info(here, current)['sha256'])
    else:
        model, info = load_verified(here)
        print('OK', info.get('model_version'))
