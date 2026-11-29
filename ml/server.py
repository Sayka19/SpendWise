"""Optional fast prediction service (keeps the model loaded in memory).

Start:  double-click ml/start_ml_service.bat   (or:  python ml/server.py)
Stop :  close its window.

The web app uses this service automatically while it runs and falls back to starting
Python per request when it does not, so it is purely a speed-up.

Safety: listens on 127.0.0.1 only, and every request must carry the secret token that
is written to ml/service_token.txt each time the service starts (ml/ is not web-accessible).
"""
import json
import secrets
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

import forecast
import predict_cli

HOST, PORT = '127.0.0.1', 5055
HERE = Path(__file__).resolve().parent
TOKEN = secrets.token_hex(24)
MAX_BODY = 20000


class Handler(BaseHTTPRequestHandler):
    def _send(self, status, payload):
        body = json.dumps(payload).encode('utf-8')
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.send_header('Connection', 'close')
        self.end_headers()
        self.wfile.write(body)

    def do_POST(self):
        if not secrets.compare_digest(self.headers.get('X-SpendWise-Token', ''), TOKEN):
            return self._send(403, {'ok': False, 'error': 'token'})
        try:
            length = int(self.headers.get('Content-Length', '0'))
        except ValueError:
            return self._send(400, {'ok': False, 'error': 'length'})
        if length > MAX_BODY:
            return self._send(413, {'ok': False, 'error': 'too_large'})
        body = self.rfile.read(length)
        if self.path == '/predict':
            return self._send(200, predict_cli.predict(body.decode('utf-8', 'replace')))
        if self.path == '/forecast':
            try:
                return self._send(200, forecast.forecast(json.loads(body or b'{}')))
            except ValueError:
                return self._send(400, {'ok': False, 'error': 'bad_input'})
        self._send(404, {'ok': False, 'error': 'not_found'})

    def log_message(self, *args):  # keep the console quiet
        pass


if __name__ == '__main__':
    predict_cli.load()
    (HERE / 'service_token.txt').write_text(TOKEN, encoding='ascii')
    print(f'SpendWise ML service ready on http://{HOST}:{PORT}  (close this window to stop)')
    ThreadingHTTPServer((HOST, PORT), Handler).serve_forever()
