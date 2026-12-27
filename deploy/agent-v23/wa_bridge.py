"""Private WhatsApp-to-V23 bridge. Reuses V23 agent.py read-only via process()."""
import hmac, json, pathlib, re, sys
sys.path.insert(0, '/app')
import agent
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

KEY = pathlib.Path('/run/wa-bridge-key').read_text().strip()

class Handler(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass
    def respond(self, obj, status=200):
        b = json.dumps(obj, ensure_ascii=False).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json; charset=utf-8')
        self.send_header('Content-Length', str(len(b)))
        self.end_headers()
        try:
            self.wfile.write(b)
        except (BrokenPipeError, ConnectionResetError):
            pass
    def do_GET(self):
        if self.path != '/healthz':
            return self.respond({'error': 'not_found'}, 404)
        return self.respond({'status': 'ok', 'backend': 'v23'})
    def do_POST(self):
        if self.path != '/answer':
            return self.respond({'error': 'not_found'}, 404)
        if not hmac.compare_digest(self.headers.get('X-WA-Bridge-Key', ''), KEY):
            return self.respond({'error': 'unauthorized'}, 401)
        try:
            n = int(self.headers.get('Content-Length', '0'))
            if not 0 < n <= 8192:
                raise ValueError()
            d = json.loads(self.rfile.read(n))
            cid, mid, q = d['customer_id'], d['message_id'], d['text']
            if not re.fullmatch(r'demo-test-wa-[0-9]{1,15}', cid):
                raise ValueError()
            if not re.fullmatch(r'wa-[A-Za-z0-9_.-]{1,190}', mid):
                raise ValueError()
            if not isinstance(q, str) or not 0 < len(q.strip()) <= 1000:
                raise ValueError()
        except Exception:
            return self.respond({'error': 'invalid_input'}, 400)
        try:
            res = agent.process(cid, mid, q.strip())
            return self.respond(res, 200)
        except Exception as exc:
            print('WA_BRIDGE_ERROR', type(exc).__name__, flush=True)
            return self.respond({'error': 'bridge_error'}, 500)

if __name__ == '__main__':
    ThreadingHTTPServer(('0.0.0.0', 8095), Handler).serve_forever()
