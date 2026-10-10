"""HMAC gateway client for Enix Platform external API read-only jobs."""
from __future__ import annotations
import hashlib, hmac, json, secrets, socket, time, urllib.error, urllib.request
from typing import Any

class GatewayError(RuntimeError): pass

class EnixExternalGateway:
    def __init__(self, base_url:str, token:str, secret:str, timeout:float=30.0)->None:
        self.base_url=base_url.rstrip('/'); self.token=token; self.secret=secret.encode(); self.timeout=timeout
        if not self.base_url.startswith('https://'): raise ValueError('Enix Platform URL must use HTTPS')
    def _call(self, action:str, path:str, payload:dict[str,Any])->dict[str,Any]:
        raw=json.dumps(payload,separators=(',',':'),ensure_ascii=False).encode(); ts=str(int(time.time())); nonce=secrets.token_urlsafe(18)
        canonical='\n'.join([action,ts,nonce,hashlib.sha256(raw).hexdigest()]); sig=hmac.new(self.secret,canonical.encode(),hashlib.sha256).hexdigest()
        req=urllib.request.Request(self.base_url+path,data=raw,method='POST',headers={'Content-Type':'application/json','X-Enix-External-Token':self.token,'X-Enix-External-Timestamp':ts,'X-Enix-External-Nonce':nonce,'X-Enix-External-Signature':sig})
        try:
            with urllib.request.urlopen(req,timeout=self.timeout) as response: body=json.loads(response.read().decode() or '{}')
        except (urllib.error.URLError,urllib.error.HTTPError,json.JSONDecodeError) as exc: raise GatewayError(str(exc)) from exc
        if not body.get('ok'): raise GatewayError(str(body.get('error') or 'Enix Platform gateway rejected request'))
        return dict(body.get('data') or {})
    def claim(self,version:str)->dict[str,Any]: return self._call('claim','/api/trading/external/v1/jobs/claim',{'hostname':socket.gethostname(),'collector_version':version})
    def submit(self,job_id:int,payload:dict[str,Any])->dict[str,Any]: return self._call('submit','/api/trading/external/v1/jobs/submit',{'job_id':job_id,'payload':payload})
    def fail(self,job_id:int,message:str)->dict[str,Any]: return self._call('fail','/api/trading/external/v1/jobs/fail',{'job_id':job_id,'message':message,'details':{'hostname':socket.gethostname()}})
