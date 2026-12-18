"""Run a private, short-lived Cloud Run integration test. Python 3.11+, authenticated gcloud."""
import argparse, datetime, http.cookiejar, json, os, re, secrets, shutil, subprocess, tempfile, time
import urllib.request, urllib.error
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
os.chdir(ROOT)
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--project', required=True)
parser.add_argument('--region', default='asia-northeast1')
args = parser.parse_args()
project, region = args.project, args.region
if not re.fullmatch(r'[a-z][a-z0-9-]{4,28}[a-z0-9]', project) or not re.fullmatch(r'[a-z]+-[a-z]+[0-9]', region):
    raise ValueError("Invalid project or region")
name = 'kiki-' + secrets.token_hex(5)
models = ROOT / 'storage/app/private/adaption'
files = [models / f for f in ('base.gguf','adapter.gguf','adapter/chat_template.jinja')]
if not all(f.is_file() for f in files):
    raise FileNotFoundError('Missing GGUF or Jinja file')
cli = shutil.which('gcloud.cmd' if os.name == 'nt' else 'gcloud')
def g(*cmd, check=True):
    r = subprocess.run([cli,*cmd,'--quiet','--project='+project],stdout=subprocess.PIPE)
    if check and r.returncode:
        raise RuntimeError('Failed: '+' '.join(cmd[:3]))
    return r.stdout.decode('utf8',errors='replace').strip()
bucket = f'gs://{project}-{name}'
prefix = f'{region}-docker.pkg.dev/{project}/{name}'
sa = f'{name}@{project}.iam.gserviceaccount.com'
loc='--location='+region
reg='--region='+region

def upload():
    print('Uploading 3 inference files to',bucket,flush=True)
    g('storage','cp',*map(str,files),bucket+'/weights/')

def create_bucket():
    g('storage','buckets','create',bucket,loc,'--soft-delete-duration=0','--uniform-bucket-level-access','--public-access-prevention')


def build():
    with tempfile.TemporaryDirectory() as temp:
        src = Path(temp)/'src'
        app=src/'app'
        for pattern in ('app/**/*.php','bootstrap/*.php','config/*.php','database/migrations/*.php',
                        'public/*.php','public/*.js','public/*.css','resources/views/*.blade.php',
                        'routes/*.php','artisan','composer.json','composer.lock','Dockerfile','.dockerignore'):
            for f in ROOT.glob(pattern):
                out=app/f.relative_to(ROOT)
                out.parent.mkdir(exist_ok=True,parents=True)
                shutil.copyfile(f,out)
        (src/'weights').mkdir()
        (src/'weights/Dockerfile').write_text('FROM ghcr.io/ggml-org/llama.cpp@sha256:bb30a85b3f1963cb1b731c0dc989a6762a5e9cfbb19005796aa0ee9cd8e01ba1\nCOPY *.gguf *.jinja /weights/\n')
        docker='gcr.io/cloud-builders/docker'
        config={'steps':[
            {'name':docker,'args':['build','-t',prefix+'/app','app']},
            {'name':'gcr.io/cloud-builders/gsutil','args':['-m','cp',bucket+'/weights/*','weights/']},
            {'name':docker,'args':['build','-t',prefix+'/model','weights']},
        ], 'images':[prefix+'/app',prefix+'/model'],'timeout':'1200s',
            'options':{'logging':'CLOUD_LOGGING_ONLY'}}
        cfg=Path(temp)/'cloudbuild.json'
        cfg.write_text(json.dumps(config))
        uid=g('builds','submit',str(src),reg,'--config='+str(cfg),'--gcs-source-staging-dir='+bucket+'/src','--async','--format=value(id)')
        print('Build',uid,flush=True)
        for _ in range(120):
            status=g('builds','describe',uid,reg,'--format=value(status)')
            if status=='SUCCESS': return
            if status not in ('QUEUED','WORKING','PENDING'): raise RuntimeError('Build '+status)
            time.sleep(10)
        raise TimeoutError('Cloud Build timeout')

def start_db():
    g('sql','instances','create',name,reg,'--database-version=MYSQL_8_0','--edition=ENTERPRISE','--tier=db-f1-micro',
      '--availability-type=zonal','--storage-size=10GB','--storage-type=SSD','--no-storage-auto-increase',
      '--no-backup','--no-deletion-protection','--no-retain-backups-on-delete','--no-final-backup','--async')
    print('Cloud SQL provisioning',name,flush=True)

def wait_db():
    for _ in range(150):
        state=g('sql','instances','describe',name,'--format=value(state)')
        if state=='RUNNABLE': return
        if state!='PENDING_CREATE': raise RuntimeError(state)
        time.sleep(10)
    raise TimeoutError('Cloud SQL timeout')


def account(create, existing=False):
    member='--member=serviceAccount:'+sa
    role='--role=roles/cloudsql.client'
    if create:
        if not existing: g('iam','service-accounts','create',name,'--display-name='+name)
        expires=(datetime.datetime.now(datetime.timezone.utc)+datetime.timedelta(hours=2)).strftime('%Y-%m-%dT%H:%M:%SZ')
        with tempfile.TemporaryDirectory() as folder:
            cond=Path(folder)/'condition.json'
            cond.write_text(json.dumps({'title':name,'expression':f"request.time < timestamp('{expires}')"}))
            for attempt in range(6):
                try:
                    g('projects','add-iam-policy-binding',project,member,role,'--condition-from-file='+str(cond),'--format=none')
                    break
                except RuntimeError:
                    if attempt==5: raise
                    time.sleep(6)
    else:
        g('projects','remove-iam-policy-binding',project,member,role,'--all','--format=none',check=False)
        g('iam','service-accounts','delete',sa,check=False)

def run_service():
    wait_db()
    password=secrets.token_urlsafe(32)
    g('sql','databases','create','notebook','--instance='+name)
    g('sql','users','create','notebook','--instance='+name,'--password='+password)
    instance=f'{project}:{region}:{name}'
    env=dict(APP_ENV='production',APP_KEY=secrets.token_hex(16),APP_DEBUG='false',LOG_CHANNEL='stderr',
             DB_CONNECTION='mysql',DB_SOCKET='/cloudsql/'+instance,DB_DATABASE='notebook',DB_USERNAME='notebook',
             DB_PASSWORD=password,SESSION_DRIVER='database',CACHE_STORE='array',SESSION_SECURE_COOKIE='true',
             ADAPTION_LOCAL_MODEL_ID='kikigaki-autoscientist')
    app={'name':'web','image':prefix+'/app','ports':[{'containerPort':8080}],'dependsOn':['inference'],
         'env':[{'name':k,'value':v} for k,v in env.items()],
         'resources':{'limits':{'cpu':'1','memory':'512Mi'},'cpuIdle':True},
         'volumeMounts':[{'name':'cloudsql','mountPath':'/cloudsql'}]}
    model={'name':'inference','image':prefix+'/model',
           'args':['-m','/weights/base.gguf','--lora','/weights/adapter.gguf','--chat-template-file','/weights/chat_template.jinja',
                   '--alias','kikigaki-autoscientist','--host','0.0.0.0','--port','8395','-ngl','0','-c','4096','-t','4','-np','1'],
           'resources':{'limits':{'cpu':'4','memory':'8Gi'},'cpuIdle':True},
           'startupProbe':{'httpGet':{'path':'/health','port':8395},'periodSeconds':5,'timeoutSeconds':3,'failureThreshold':45}}
    template={'serviceAccount':sa,'scaling':{'maxInstanceCount':1},'maxInstanceRequestConcurrency':1,
              'timeout':'240s','executionEnvironment':'EXECUTION_ENVIRONMENT_GEN2','containers':[app,model],
              'volumes':[{'name':'cloudsql','cloudSqlInstance':{'instances':[instance]}}]}
    token=g('auth','print-access-token')
    base='https://run.googleapis.com/v2/'
    def api(path,data=None):
        req=urllib.request.Request(base+path,data=data,headers={'Authorization':'Bearer '+token,'Content-Type':'application/json'})
        try:
            with urllib.request.urlopen(req,timeout=40) as res: return json.load(res)
        except urllib.error.HTTPError as exc:
            raise RuntimeError(json.load(exc)['error']['message'].replace(password,'***').replace(env['APP_KEY'],'***')) from None
    path=f'projects/{project}/locations/{region}/services'
    op=api(path+'?serviceId='+name,json.dumps({'template':template}).encode())
    print('Cloud Run deploying',name,flush=True)
    for _ in range(100):
        time.sleep(5)
        status=api(op['name'])
        if status.get('error'): raise RuntimeError(status['error']['message'])
        if status.get('done'): return status['response']['uri']
    raise TimeoutError('Cloud Run did not become ready')

def verify(url):
    if not re.fullmatch('https://'+name+r'-[a-z0-9.-]+\.run\.app',url):
        raise ValueError('Unexpected service URL')
    opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    headers={'Authorization':'Bearer '+g('auth','print-identity-token')}
    with opener.open(urllib.request.Request(url,headers=headers),timeout=150) as r:
        html=r.read().decode()
        if 'notebook.js' not in html: raise RuntimeError('Landing page not found')
        print('Laravel HTTP',r.status,flush=True)
    csrf=re.search(r'name="csrf-token" content="([^"]+)"',html).group(1)
    headers.update({'X-CSRF-TOKEN':csrf,'Content-Type':'application/json','Accept':'application/json'})
    if '専用モデル・ローカル推論' not in html: raise RuntimeError('Model mode is not enabled')
    def post(route,**payload):
        req=urllib.request.Request(url+'/'+route,data=json.dumps(payload).encode(),headers=headers)
        with opener.open(req,timeout=180) as r:
            print(route,'HTTP',r.status,flush=True)
            return json.load(r)
    answers=['曲げ工数は2時間見てください。','張り出しが長いので、板が跳ねないように1枚ずつ支えます。','張り出しが短い板なら支えなくてもいい。']
    for step,answer in enumerate(answers):
        result=post('answer',step=step,answer=answer)
        if step<2:
            question=result['prompt']['question']
            if not question.strip(): raise RuntimeError('Empty question')
            print('Generated',ascii(question),flush=True)
    card=result['card']
    if set(card['fields'])!={'situation','evidence','risk','decision','reason'}:
        raise RuntimeError('Invalid generated card')
    # Simulate human corrections on a synthetic test case, then read back from SQL.
    fields=dict(situation='8か所を曲げる',evidence='図面の張り出し',risk='板が跳ねる',
                decision='2時間を見込む',reason='1枚ずつ支えるため。例外：張り出しが短い板。')
    post('save',approve=True,fields=fields,minutes=120)
    estimate=post('estimate',variant='same',exception='match')
    if (estimate['minutes']!=120 or estimate['source']['id']!=card['id'] or
        estimate['source']['answers']!=answers or estimate['basis']!=fields['reason']):
        raise RuntimeError('SQL readback failed')
    if post('estimate',variant='short',exception='match')['minutes'] is not None:
        raise RuntimeError('Exception did not block estimate')
    print('Verified model mode, two questions, five card fields, SQL readback, 120 minutes and exception',flush=True)

def cleanup(resources):
    """Delete only resources created for this randomly named run."""
    print('Cleaning up',name,flush=True)
    if 'run' in resources:
        g('run','services','delete',name,reg,'--async',check=False)
    if 'sql' in resources:
        # SQL cannot process deletion during an in-progress creation.
        for _ in range(100):
            state=g('sql','instances','describe',name,'--format=value(state)',check=False)
            if state != 'PENDING_CREATE': break
            time.sleep(12)
        g('sql','instances','delete',name,'--async',check=False)
    if 'repo' in resources:
        g('artifacts','repositories','delete',name,loc,'--async',check=False)
    if 'account' in resources:
        account(False)
    if 'bucket' in resources:
        g('storage','rm','--recursive',bucket,check=False)
    checks={
        'run':('run','services','list',reg,'--format=value(metadata.name)'),
        'sql':('sql','instances','list','--format=value(name)'),
        'repo':('artifacts','repositories','list',loc,'--format=value(name)'),
        'account':('iam','service-accounts','list','--format=value(email)'),
        'binding':('projects','get-iam-policy',project,'--format=json'),
        'bucket':('storage','buckets','list','--format=value(name)'),
    }
    for _ in range(60):
        for key,cmd in list(checks.items()):
            if name not in g(*cmd):
                print('Absent:',key,flush=True)
                del checks[key]
        if not checks: return
        time.sleep(10)
    raise RuntimeError('Confirm cleanup manually: '+name+' '+str(list(checks)))

def main():
    resources=set()
    print('Verification ID',name,flush=True)
    try:
        create_bucket()
        resources.add('bucket')
        upload()
        g('artifacts','repositories','create',name,'--repository-format=docker',loc)
        resources.add('repo')
        start_db()
        resources.add('sql')
        build()
        resources.add('account')
        account(True)
        resources.add('run')
        verify(run_service())
    finally:
        cleanup(resources)

if __name__=='__main__':
    main()



