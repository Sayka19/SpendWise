"""Calendar-aware monthly expense forecast; range is descriptive, not a confidence interval."""
import json
import sys
import math
import re


def month_index(value):
    if not isinstance(value, str) or not re.fullmatch(r"[0-9]{4}-(0[1-9]|1[0-2])", value):
        raise ValueError('invalid month')
    year, month = map(int, value.split('-'))
    return year * 12 + month - 1


def forecast(payload):
    try:
        if not isinstance(payload, dict):
            raise ValueError('invalid payload')
        rows = [(month_index(m), float(v)) for m, v in payload.get('months', [])]
        if any(not math.isfinite(v) or v < 0 for _, v in rows):
            raise ValueError('invalid amount')
        rows.sort()
        if len({m for m, _ in rows}) != len(rows):
            raise ValueError('duplicate month')
        rows = rows[-6:]
        target = payload.get('target_month')
        if target is None:
            if not rows:
                return {'ok': True, 'enough_data': False, 'months_used': 0}
            year, month = divmod(rows[-1][0] + 1, 12)
            target = f'{year:04d}-{month + 1:02d}'
        t = month_index(target)
        if rows and t <= rows[-1][0]:
            raise ValueError('target must follow history')
    except (TypeError, ValueError, OverflowError):
        return {'ok': False, 'error': 'bad_input'}
    n = len(rows)
    if n < 3:
        return {'ok': True, 'enough_data': False, 'months_used': n, 'target_month': target}
    vals = [v for _, v in rows]
    avg = sum(vals) / n
    try:
        import numpy as np
        from sklearn.linear_model import Ridge
    except ImportError:
        prediction = avg
        method = 'average of recent months (regression unavailable)'
    else:
        X = np.array([m - rows[0][0] for m, _ in rows], dtype=float).reshape(-1, 1)
        y = np.array(vals)
        reg = Ridge(alpha=1.0).fit(X, y)
        trend = float(reg.predict([[t - rows[0][0]]])[0])
        prediction = max(0.0, 0.6 * trend + 0.4 * avg)
        method = 'calendar-aware ridge regression (blended with average)'
    sd = math.sqrt(sum((v - avg) ** 2 for v in vals) / n)
    return {'ok': True, 'enough_data': True, 'months_used': n,
            'target_month': target, 'prediction': round(prediction, 2),
            'low': round(max(0.0, prediction - sd), 2),
            'high': round(prediction + sd, 2), 'method': method}


def main():
    try:
        payload = json.loads(sys.stdin.read() or '{}')
    except ValueError:
        payload = None
    print(json.dumps(forecast(payload)))


if __name__ == '__main__':
    main()
