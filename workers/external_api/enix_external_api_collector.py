"""Enix Platform 2.1.0 external read-only API collector loop."""
from __future__ import annotations
import argparse, json, logging, time
from pathlib import Path
from typing import Any
from enix_gateway import EnixExternalGateway
from provider_adapters import build_adapter
from read_only_http import ReadOnlyHttpClient
VERSION='2.1.0'

def load_config(path:str)->dict[str,Any]:
    data=json.loads(Path(path).read_text(encoding='utf-8'))
    base_url = str(data.get('enix_platform_url') or data.get('enixcms_url') or '').strip()
    if not base_url: raise ValueError('Missing config field: enix_platform_url')
    for field in ('worker_token','worker_secret'):
        if not str(data.get(field) or '').strip(): raise ValueError(f'Missing config field: {field}')
    data['enix_platform_url'] = base_url
    return data

def process_once(gateway:EnixExternalGateway)->bool:
    job=gateway.claim(VERSION); job_id=int(job.get('job_id') or 0)
    if not job_id: return False
    try:
        config=dict(job.get('config') or {}); provider=str(job.get('provider') or '')
        transport=ReadOnlyHttpClient(str(job.get('api_base_url') or ''),timeout=30.0,allow_local_unverified_tls=bool(config.get('allow_local_unverified_tls')))
        adapter=build_adapter(provider,transport,dict(job.get('credentials') or {}),config)
        payload=adapter.collect(); payload['provider']=provider
        gateway.submit(job_id,payload); logging.info('Submitted job %s for %s',job_id,provider); return True
    except Exception as exc:
        logging.exception('External read-only job %s failed',job_id)
        try: gateway.fail(job_id,str(exc)[:900])
        except Exception: logging.exception('Unable to report failed job %s',job_id)
        return True

def main()->int:
    parser=argparse.ArgumentParser();parser.add_argument('--config',default='config.json');parser.add_argument('--once',action='store_true');args=parser.parse_args()
    cfg=load_config(args.config);logging.basicConfig(level=logging.INFO,format='%(asctime)s %(levelname)s %(message)s')
    gateway=EnixExternalGateway(str(cfg['enixcms_url']),str(cfg['worker_token']),str(cfg['worker_secret']))
    while True:
        process_once(gateway)
        if args.once: return 0
        time.sleep(max(5,int(cfg.get('poll_seconds') or 30)))
if __name__=='__main__': raise SystemExit(main())
