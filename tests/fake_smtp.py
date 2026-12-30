import socketserver, base64, sys, json
LOG = '/tmp/smtp.log'
class H(socketserver.StreamRequestHandler):
    def w(self, s): self.wfile.write((s + '\r\n').encode())
    def handle(self):
        self.w('220 fake ready'); data = False; msg = []; rec = {'rcpt': [], 'auth': []}
        while True:
            l = self.rfile.readline().decode(errors='replace').rstrip('\r\n')
            if not l and not data: break
            if data:
                if l == '.': data = False; self.w('250 queued'); rec['msg'] = '\n'.join(msg); continue
                msg.append(l[1:] if l.startswith('..') else l); continue
            u = l.upper()
            if u.startswith('EHLO'): self.w('250-fake'); self.w('250 AUTH LOGIN')
            elif u.startswith('AUTH LOGIN'): self.w('334 VXNlcm5hbWU6'); rec['auth'].append(base64.b64decode(self.rfile.readline()).decode()); self.w('334 UGFzc3dvcmQ6'); rec['auth'].append(base64.b64decode(self.rfile.readline()).decode()); self.w('235 ok')
            elif u.startswith('MAIL FROM'): rec['from'] = l; self.w('250 ok')
            elif u.startswith('RCPT TO'): rec['rcpt'].append(l); self.w('250 ok')
            elif u == 'DATA': data = True; self.w('354 go')
            elif u == 'QUIT': self.w('221 bye'); break
            else: self.w('250 ok')
        open(LOG, 'a').write(json.dumps(rec) + '\n')
socketserver.TCPServer.allow_reuse_address = True
socketserver.ThreadingTCPServer(('127.0.0.1', 2525), H).serve_forever()
