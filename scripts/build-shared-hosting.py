"""Build an isolated, reduced InfinityFree test upload; never exports the local database."""
import argparse,base64,datetime,hashlib,json,os,secrets,shutil,subprocess,time,zipfile
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]

def run(args,**kw):
 r=subprocess.run(args,cwd=ROOT,stdout=subprocess.PIPE,stderr=subprocess.PIPE,**kw)
 if r.returncode:raise RuntimeError('Build step failed: '+args[0]+' '+args[1]+': '+r.stderr.decode(errors='replace')[-1600:])
 return r.stdout

def main():
 stamp=datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%d-%H%M%S')+'-'+secrets.token_hex(2)
 out=ROOT/'releases'/('infinityfree-test-'+stamp);out.mkdir(parents=True)
 public=out/'htdocs';private=public/'_private'/'eduverse';private.mkdir(parents=True)
 network='eduverse-ai_default';image='eduverse-ai-app';build_container='eduverse-pack-'+secrets.token_hex(4);db_container='eduverse-packdb-'+secrets.token_hex(4);password=secrets.token_hex(24)
 build_created=db_created=False
 envfile=ROOT/'tmp'/('shared-build-'+stamp+'.env')
 try:
  run(['docker','compose','build','app'])
  run(['docker','create','--name',build_container,image,'composer','install','--no-dev','--optimize-autoloader','--no-interaction','--no-scripts']);build_created=True
  run(['docker','start','-a',build_container])
  for name in ['app','vendor','spark','composer.json','composer.lock']:
   run(['docker','cp',build_container+':/var/www/html/'+name,str(private/name)])
  run(['docker','cp',build_container+':/var/www/html/public/.',str(public)])
  shutil.copytree(ROOT/'docs',private/'docs')
  # Point the single public entry point at the protected project root.
  index=public/'index.php';text=index.read_text();old="FCPATH . '../app/Config/Paths.php'";assert old in text
  index.write_text(text.replace(old,"FCPATH . '_private/eduverse/app/Config/Paths.php'"))
  writable=private/'writable'
  for name in ['cache','logs','session','uploads']: (writable/name).mkdir(parents=True,exist_ok=True)
  (public/'_private'/'.htaccess').write_text('Require all denied\n')
  (public/'.htaccess').write_text('''Options -Indexes
DirectoryIndex index.php
RewriteEngine On
RewriteRule ^_private(?:/|$) - [F,L,NC]
RewriteRule (^|/)\\.(?!well-known/) - [F,L]
RewriteCond %{HTTP:Authorization} .
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
<FilesMatch "(?i)\\.(?:sql|log|bak|zip)$">
 Require all denied
</FilesMatch>
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^(.*)$ index.php/$1 [L,QSA]
''')
  env=f'''CI_ENVIRONMENT = production
app.baseURL = 'https://eduverse.freehosting.dev/'
app.indexPage = ''
app.forceGlobalSecureRequests = true
database.default.hostname = sql204.infinityfree.com
database.default.database = if0_43575636_eduverse
database.default.username = if0_43575636
database.default.password = REPLACE_WITH_ROTATED_DATABASE_PASSWORD
database.default.DBDriver = MySQLi
database.default.port = 3306
database.default.charset = utf8mb4
database.default.DBCollat = utf8mb4_unicode_ci
database.default.DBDebug = false
encryption.key = hex2bin:{secrets.token_hex(32)}
EDUVERSE_HOSTING_PROFILE = infinityfree_test
EDUVERSE_AI_CREDENTIAL_KEY = {base64.b64encode(secrets.token_bytes(32)).decode()}
EDUVERSE_AI_PROVIDERS = openai,groq,openrouter
EDUVERSE_AI_API_KEY =
EDUVERSE_AI_MODEL =
EDUVERSE_AI_ALLOWED_WORKSPACES =
EDUVERSE_AI_MAX_WORKSPACE_DAILY = 30
EDUVERSE_AI_MAX_LEARNER_DAILY = 5
EDUVERSE_AI_PLATFORM_DAILY_CAP = 100
EDUVERSE_AI_RETENTION_DAYS = 30
EDUVERSE_ACCOUNT_URL = https://eduverse.freehosting.dev/
EDUVERSE_PUBLIC_URL = https://eduverse.freehosting.dev/
EDUVERSE_PUBLIC_INDEXING = false
EDUVERSE_SMTP_HOST =
EDUVERSE_SMTP_USER =
EDUVERSE_SMTP_PASSWORD =
EDUVERSE_SMTP_ENCRYPTION = tls
EDUVERSE_SMTP_PORT = 587
EDUVERSE_SMTP_FROM =
EDUVERSE_LEARNING_REQUIRE_SCAN = false
'''
  (private/'.env').write_text(env)
  (public/'hosting-check.php').write_text('''<?php
header('Content-Type: application/json');header('Cache-Control: no-store');
$checks=['php_8_3_or_newer'=>PHP_VERSION_ID>=80300];
foreach(['intl','mbstring','mysqli','fileinfo','openssl','gd','zip'] as $extension)$checks['extension_'.$extension]=extension_loaded($extension);
$checks['private_config_present']=is_file(__DIR__.'/_private/eduverse/.env');
$checks['writable_storage']=is_writable(__DIR__.'/_private/eduverse/writable');
http_response_code(in_array(false,$checks,true)?503:200);
echo json_encode(['ready'=>!in_array(false,$checks,true),'checks'=>$checks,'note'=>'This checks PHP prerequisites only. Verify /_private/eduverse/.env returns 403 before entering real credentials. Delete hosting-check.php after setup.']);
''')
  print('Building a fresh MariaDB schema; no local user data is exported.',flush=True)
  run(['docker','run','-d','--name',db_container,'--network',network,'-e','MARIADB_ROOT_PASSWORD='+password,'-e','MARIADB_DATABASE=eduverse','mariadb:11.4','--character-set-server=utf8mb4','--collation-server=utf8mb4_unicode_ci']);db_created=True
  for _ in range(60):
   r=subprocess.run(['docker','exec','-e','MYSQL_PWD='+password,db_container,'mariadb','-h127.0.0.1','-uroot','-N','-e','SELECT 1'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
   if r.returncode==0:break
   time.sleep(1)
  else:raise RuntimeError('Disposable MariaDB did not start.')
  envfile.write_text('CI_ENVIRONMENT=production\ndatabase.default.hostname='+db_container+'\ndatabase.default.database=eduverse\ndatabase.default.username=root\ndatabase.default.password='+password+'\ndatabase.default.DBCollat=utf8mb4_unicode_ci\n')
  args=['docker','run','--rm','--network',network,'--env-file',str(envfile),'-v',str(envfile)+':/var/www/html/.env:ro',image,'php','spark','migrate','--all']
  migration=run(args).decode();assert 'Migrations complete.' in migration,migration;(out/'migration-verification.txt').write_text(migration)
  counts=run(['docker','exec','-e','MYSQL_PWD='+password,db_container,'mariadb','-h127.0.0.1','-N','-B','-uroot','eduverse','-e','SELECT COUNT(*) FROM users; SELECT COUNT(*) FROM migrations;']).decode().splitlines()
  assert counts[0]=='0', 'Only an empty database may be packaged'
  sql=run(['docker','exec','-e','MYSQL_PWD='+password,db_container,'mariadb-dump','-h127.0.0.1','-uroot','--skip-comments','--skip-add-locks','--no-tablespaces','eduverse']).decode()
  sql=sql.replace('utf8mb4_uca1400_ai_ci','utf8mb4_unicode_ci')
  sql='\n'.join(line for line in sql.splitlines() if not line.startswith('/*M!999999'))+'\n'
  database=out/'database';database.mkdir();(database/'01-empty-schema.sql').write_text(sql,encoding='utf-8')
  (database/'02-grant-your-owner.sql').write_text('''-- Run only AFTER registering your own workspace and owner account.
-- Replace both placeholders. This must identify YOUR account, not another user.
INSERT INTO platform_operators(user_id,granted_at)
SELECT u.id,UTC_TIMESTAMP() FROM users u
JOIN tenants t ON t.id=u.tenant_id
JOIN tenant_memberships m ON m.user_id=u.id AND m.tenant_id=u.tenant_id
WHERE u.email='REPLACE_WITH_YOUR_OWNER_EMAIL' AND t.slug='REPLACE_WITH_YOUR_WORKSPACE_SLUG'
AND m.role='organization_owner' AND u.status='active' AND t.access_status='active'
ON DUPLICATE KEY UPDATE user_id=platform_operators.user_id;
''')
  shutil.copyfile(ROOT/'docs/shared-hosting-test.md',out/'READ-ME-FIRST.md')
  # Ensure no local secrets, test accounts, development tools or oversized host files enter the upload.
  forbidden=['phpunit','sebastian','nikic','myclabs','theseer']
  assert not any((private/'vendor'/name).exists() for name in forbidden)
  files=[p for p in out.rglob('*') if p.is_file()]
  oversized=[str(p.relative_to(out)) for p in files if p.stat().st_size>9_900_000]
  if oversized:raise RuntimeError('Files exceed the shared-hosting upload ceiling: '+', '.join(oversized))
  manifest={'profile':'infinityfree_test','database':'Fresh MariaDB 11.4 schema; zero users','migrations':int(counts[1]),'files':len(files),'upload_directory':'htdocs','pdf_enabled':False,'server_video_processing_enabled':False,'background_workers_available':False,'host_tested':False,'created_utc':datetime.datetime.now(datetime.timezone.utc).isoformat()}
  (out/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
  archive=out.with_suffix('.zip')
  with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
   for p in out.rglob('*'):
    if p.is_file():z.write(p,p.relative_to(out))
  print(json.dumps({'package':str(archive),'extracted':str(out),'size_bytes':archive.stat().st_size,**manifest},indent=2),flush=True)
 finally:
  envfile.unlink(missing_ok=True)
  if build_created:run(['docker','rm','-f',build_container])
  if db_created:run(['docker','rm','-f',db_container])

if __name__=='__main__':main()
