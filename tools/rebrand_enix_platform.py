from pathlib import Path
import sys,json,hashlib,zipfile,re
root=Path(sys.argv[1] if len(sys.argv)>1 else '.').resolve()
# Collect branded basenames before rename, then update references safely.
rename_pairs=[]
for p in sorted(root.rglob('*')):
    if not p.is_file() or '.git' in p.parts: continue
    n=p.name
    nn=n.replace('EnixCMS','EnixPlatform').replace('enixcms-mt5-collector','enix-platform-mt5-collector')
    if nn!=n: rename_pairs.append((n,nn))
# Text brand pass; migrations/base schemas remain byte-stable for checksum compatibility.
skip={'.zip','.png','.jpg','.jpeg','.gif','.webp','.ico','.woff','.woff2','.ttf','.eot','.pdf','.mp3','.mp4','.sqlite','.gz','.tar','.7z'}
special=[('EnixCMSBackups','EnixPlatformBackups'),('EnixCMS-DashboardHealth','EnixPlatform-DashboardHealth'),('EnixCMS-M3U-Checker','EnixPlatform-M3U-Checker'),('enixcms-mt5-collector','enix-platform-mt5-collector'),('enixcms-mt4-snapshot','enix-platform-mt4-snapshot'),('enixcms-mt4-bridge','enix-platform-mt4-bridge'),('enixcms-ctrader-','enix-platform-ctrader-'),('enixcms-perf-seed','enix-platform-perf-seed'),('enixcms-footer-builder-pack','enix-platform-footer-builder-pack'),('/etc/enixcms/','/etc/enix-platform/'),('/var/www/enixcms','/var/www/enix-platform'),('https://enixcms.local','https://enix-platform.local'),('enixcms-2.3.46n16-clean-20261009','enix-platform-2.3.46n16-clean-20261010')]
changed=0
for p in sorted(root.rglob('*')):
    if not p.is_file() or '.git' in p.parts or p.suffix.lower() in skip: continue
    rel=p.relative_to(root).as_posix()
    if rel.startswith('data/migrations/') or rel in {'install/schema_1_8_00.sql','install/schema.sql','install/schema_forum.sql'}: continue
    try:s=p.read_text('utf-8')
    except:continue
    o=s
    for a,b in rename_pairs+special:s=s.replace(a,b)
    s=s.replace('ENIX CMS','ENIX PLATFORM').replace('Enix CMS','Enix Platform').replace('EnixCMS','Enix Platform').replace('ENIXCMS','ENIX_PLATFORM')
    if s!=o:p.write_text(s,'utf-8');changed+=1
# Rename branded files.
for p in sorted(root.rglob('*'),reverse=True):
    if not p.is_file() or '.git' in p.parts:continue
    nn=p.name.replace('EnixCMS','EnixPlatform').replace('enixcms-mt5-collector','enix-platform-mt5-collector')
    if nn!=p.name:
        t=p.with_name(nn)
        if t.exists():t.unlink()
        p.rename(t)
# External worker config key: new name + legacy read alias.
cfg=root/'workers/external_api/config.example.json'
if cfg.exists():cfg.write_text(cfg.read_text('utf-8').replace('"enixcms_url"','"enix_platform_url"'),'utf-8')
p=root/'workers/external_api/enix_external_api_collector.py'
if p.exists():
    s=p.read_text('utf-8')
    s=s.replace("    for field in ('enixcms_url','worker_token','worker_secret'):\n        if not str(data.get(field) or '').strip(): raise ValueError(f'Missing config field: {field}')\n    return data","    base_url = str(data.get('enix_platform_url') or data.get('enixcms_url') or '').strip()\n    if not base_url: raise ValueError('Missing config field: enix_platform_url')\n    for field in ('worker_token','worker_secret'):\n        if not str(data.get(field) or '').strip(): raise ValueError(f'Missing config field: {field}')\n    data['enix_platform_url'] = base_url\n    return data")
    s=s.replace("gateway=EnixExternalGateway(base_url,str(cfg['worker_token']),str(cfg['worker_secret']))","gateway=EnixExternalGateway(str(cfg['enix_platform_url']),str(cfg['worker_token']),str(cfg['worker_secret']))")
    p.write_text(s,'utf-8')
# High-visibility wording.
ui={
'install/index.php':[('Повторный запуск установщика после инициализации CMS запрещен.','Повторный запуск установщика после инициализации Enix Platform запрещён.'),('Ошибка установки CMS.','Ошибка установки Enix Platform.'),('полная CMS и вся административная панель','вся Enix Platform и административная панель'),('База будет создана в <code>data/sqlite/enixcms.sqlite</code>.<br>','База будет создана в локальном каталоге <code>data/sqlite/</code>.<br>')],
'admin/views/updates/index.php':[('Центр обновлений CMS','Центр обновлений Enix Platform'),('Архив релиза CMS','Архив релиза Enix Platform'),('CMS сначала создаст','Enix Platform сначала создаст'),('Применить обновление CMS','Применить обновление Enix Platform'),('Откатить CMS','Откатить Enix Platform')],
'admin/views/factory_reset/index.php':[('Фабричный сброс CMS','Фабричный сброс Enix Platform'),('CMS пересоберёт','Enix Platform пересоберёт'),('CMS удалит','Enix Platform удалит'),('Точно вернуть CMS','Точно вернуть Enix Platform')],
'admin/views/backup/index.php':[('Центр обновлений CMS','Центр обновлений Enix Platform'),('релиз CMS','релиз Enix Platform')],
'admin/views/restore_center/index.php':[('Перед восстановлением CMS','Перед восстановлением Enix Platform'),('CMS создаст snapshot','Enix Platform создаст snapshot'),('файлы CMS','файлы Enix Platform')],
'admin/views/dashboard/index.php':[('<span>CMS</span>','<span>Платформа</span>'),('<span>Модули CMS</span>','<span>Модули платформы</span>')],
'admin/views/failover/index.php':[('аварийного режима CMS','аварийного режима Enix Platform'),('готовности CMS','готовности Enix Platform'),('горячее зеркало CMS','горячее зеркало Enix Platform'),('Готовность всей CMS','Готовность всей платформы')],
'admin/services/AdminUpdateCenterService.php':[('поверх рабочей CMS','поверх рабочей Enix Platform')],
'core/Services/CoreReleaseValidatorService.php':[('поверх рабочей CMS','поверх рабочей Enix Platform')],
'index.php':[('журнале CMS.','журнале Enix Platform.')]
}
for rel,pairs in ui.items():
    p=root/rel
    if not p.exists():continue
    s=p.read_text('utf-8')
    for a,b in pairs:s=s.replace(a,b)
    p.write_text(s,'utf-8')
# Metadata.
p=root/'RELEASE.json';d=json.loads(p.read_text('utf-8'));d.update(product='Enix Platform',revision='enix-platform-rebrand-20261010',build='production-enix-platform-20261010',package='enix-platform-2.3.46n16-clean-20261010.zip',summary='Чистый релиз Enix Platform с адаптивными проверенными точками отката.');p.write_text(json.dumps(d,ensure_ascii=False,indent=2)+'\n','utf-8')
p=root/'enix-release.json';d=json.loads(p.read_text('utf-8'));d.update(name='Enix Platform clean source release',title='Enix Platform 2.3.46n16 — audited clean release',summary='Production-oriented clean source release of Enix Platform with adaptive verified rollback points.',package_id='enix-platform-2.3.46n16-clean-20261010');p.write_text(json.dumps(d,ensure_ascii=False,indent=2)+'\n','utf-8')
p=root/'meta/manifest.json';d=json.loads(p.read_text('utf-8'));d.update(product='Enix Platform',build='production-enix-platform-20261010');p.write_text(json.dumps(d,ensure_ascii=False,indent=2)+'\n','utf-8')
# Rebuild worker zips under new names.
for d in sorted((root/'workers').iterdir()):
    if not d.is_dir():continue
    zips=list(d.glob('*.zip'))
    if not zips:continue
    zname=zips[0].name
    for x in list(d.glob('*.zip'))+list(d.glob('*.sha256')):x.unlink()
    zp=d/zname
    files=[x for x in d.rglob('*') if x.is_file() and x.suffix.lower() not in {'.zip','.sha256'}]
    with zipfile.ZipFile(zp,'w',zipfile.ZIP_DEFLATED,compresslevel=9) as z:
        for x in sorted(files):
            i=zipfile.ZipInfo(x.relative_to(d).as_posix(),(2026,10,10,0,0,0));i.compress_type=zipfile.ZIP_DEFLATED;i.external_attr=0o100644<<16;z.writestr(i,x.read_bytes(),compress_type=zipfile.ZIP_DEFLATED,compresslevel=9)
    h=hashlib.sha256(zp.read_bytes()).hexdigest();(d/(zp.stem+'.sha256')).write_text(f'{h}  {zp.name}\n','utf-8')
stale=root/'artifacts/enix_adaptive_backup_changed_sources.tar.gz'
if stale.exists():stale.unlink()
print(json.dumps({'changed_text_files':changed,'brand':'Enix Platform'},ensure_ascii=False))
