#!/usr/bin/env python3
"""Behaviour checks for the API. Each one states what the system must do.

It writes and archives rows, so it only runs against a local server with a
throwaway database loaded with db/seeds/demo_seed.php. See instructions.md.

  GSB_URL=http://127.0.0.1:8099 GSB_DB=gsb_test GSB_MYSQL="mysql -u root" python3 scripts/test_behaviour.py
"""
import datetime,http.cookiejar,json,os,shlex,subprocess,sys,time,urllib.error,urllib.request,uuid
B=os.environ.get('GSB_URL','http://127.0.0.1:8099'); DB=os.environ.get('GSB_DB','gsb_test'); MYSQL=shlex.split(os.environ.get('GSB_MYSQL','mysql -u root'))
if not B.startswith(('http://127.0.0.1:','http://localhost:')) or 'test' not in DB: sys.exit('Local test database only (its name must contain "test").')
class C:
    def __init__(s,email=None,pw='demo1234'):
        s.o=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()));s.t=''
        if email:
            r=s('POST','/api/auth/login.php',{'email':email,'password':pw});s.login=r
            s.t=(r[1] or {}).get('csrf_token','') if isinstance(r[1],dict) else ''
        else: s.t=s('GET','/api/auth/csrf.php')[1].get('csrf_token','')
    def __call__(s,m,p,b=None,raw=False):
        q=urllib.request.Request(B+p,method=m,data=None if b is None else json.dumps(b).encode(),headers={'Content-Type':'application/json','X-CSRF-Token':s.t})
        try: r=s.o.open(q,timeout=30)
        except urllib.error.HTTPError as e: r=e
        t=r.read().decode('utf8','replace')
        if raw: return r.status,t,dict(r.headers)
        try:return r.status,json.loads(t)
        except Exception:return r.status,t
WHO={'admin':('admin@local.test','admin1234'),'teacher':('teacher1@demo.gebriel','demo1234'),'student':('student8@demo.gebriel','demo1234'),'parent':('parent24@demo.gebriel','demo1234'),'staff':('head-mezmur@demo.gebriel','demo1234')}
def q(s):
    r=subprocess.run(MYSQL+[DB,'-Ne',s],capture_output=True,text=True)
    if r.returncode: raise Exception(r.stderr)
    return [l.split('\t') for l in r.stdout.strip().split('\n') if l]
def q1(s): r=q(s); return r[0][0] if r else None
R=[]
SH,SN=map(int,os.environ.get('GSB_SHARD','0/1').split('/')); NO=[-1]  # "1/4" runs every 4th check, for parallel runs on separate databases
def t(name):
    def d(f):
        NO[0]+=1
        if NO[0]%SN!=SH: return
        t0=time.time()
        try: ok=f(); msg=''
        except Exception as e: ok=False; msg=f'  [{type(e).__name__}: {str(e)[:140]}]'
        R.append(ok); print(f"{'PASS' if ok else 'FAIL'} {time.time()-t0:5.1f}s {name}{msg}",flush=True)
    return d
A=C(*WHO['admin']); U=uuid.uuid4().hex[:6]
D=datetime.date.today
def mk(role,**k):
    e=f'{role}{uuid.uuid4().hex[:6]}@t.t'; r=A('POST','/api/admin/users/',dict(role=role,email=e,first_name='Ab',last_name='Cd',password='pw123456',**k)); assert r[0]==201,r
    return r[1]['user_id'],e
def readd(path,body,key='id'):
    a=A('POST',path,body); assert a[0] in(200,201),a
    d=A('DELETE',path,{'id':a[1][key]}); assert d[0]==200,d
    b=A('POST',path,body)
    if b[0] in(200,201): A('DELETE',path,{'id':b[1][key]})  # leave nothing active, so the suite can run again
    return b[0] in(200,201)
TERM=q1("select id from academic_terms where is_current=1 and is_archived=0"); LV=q1("select id from class_levels where is_archived=0 limit 1"); TR=q1("select id from education_tracks where is_archived=0 limit 1"); DP=q1("select id from departments where slug='mezmur'")
@t('archive user ends live session')
def _():
    i,e=mk('teacher'); c=C(e,'pw123456'); assert c('GET','/api/teacher/classes/')[0]==200
    A('DELETE','/api/admin/users/',{'id':i}); return c('GET','/api/teacher/classes/')[0] in(401,403)
@t('role change applies to live session')
def _():
    i,e=mk('staff'); c=C(e,'pw123456'); p=q1(f'select id from people where user_id={i}'); assert c('GET','/api/staff/departments.php')[0]==200
    A('PUT','/api/admin/people/login.php',{'person_id':int(p),'role':'parent'}); return c('GET','/api/staff/departments.php')[0] in(401,403)
@t('password reset ends live session')
def _():
    i,e=mk('staff'); c=C(e,'pw123456'); p=q1(f'select id from people where user_id={i}')
    A('PUT','/api/admin/people/login.php',{'person_id':int(p),'password':'newpass123'}); return c('GET','/api/staff/departments.php')[0] in(401,403)
@t('login rate limit after repeated failures')
def _():
    e=f'x{U}@t.t'; return any(C(e,'bad').login[0]==429 for _ in range(12))
@t('admin cannot archive own account')
def _():
    i,e=mk('admin'); c=C(e,'pw123456'); r=c('DELETE','/api/admin/users/',{'id':i}); return r[0] in(409,422)
@t('archive user closes person, enrolment, memberships, assignments')
def _():
    i,e=mk('teacher',department_ids=[int(DP)]); tid=q1(f'select id from teachers where user_id={i}'); cl=q1('select id from classes where is_archived=0 limit 1'); sb=A('POST','/api/admin/subjects/',{'name':'S'+uuid.uuid4().hex[:5]})[1]['id']
    A('POST','/api/admin/assignments/',{'teacher_id':int(tid),'class_id':int(cl),'subject_id':sb,'start_date':'2026-01-01'}); A('DELETE','/api/admin/users/',{'id':i})
    return q(f'select p.is_archived,(select count(*) from department_memberships m where m.person_id=p.id and m.is_archived=0),(select count(*) from teacher_subject_assignments a where a.teacher_id={tid} and a.is_archived=0) from people p where p.user_id={i}')[0]==['1','0','0']
@t('unarchive user restores person')
def _():
    i,e=mk('student'); A('DELETE','/api/admin/users/',{'id':i}); A('PUT','/api/admin/users/',{'id':i,'is_archived':0}); return q1(f'select is_archived from people where user_id={i}')=='0' and C(e,'pw123456').login[0]==200
@t('archive person disables their login')
def _():
    i,e=mk('staff'); p=q1(f'select id from people where user_id={i}'); A('DELETE','/api/admin/people/',{'id':int(p)}); return C(e,'pw123456').login[0]==401
@t('grant teacher login creates teacher profile')
def _():
    p=A('POST','/api/admin/people/',{'first_name':'G','last_name':'T'})[1]['id']; r=A('POST','/api/admin/people/login.php',{'person_id':p,'email':f'g{U}@t.t','role':'teacher'}); return int(q1(f"select count(*) from teachers where user_id={r[1]['user_id']} and person_id={p}"))==1
@t('revoked login email can be granted again')
def _():
    p=A('POST','/api/admin/people/',{'first_name':'G','last_name':'T'})[1]['id']; b={'person_id':p,'email':f'rg{U}@t.t','role':'staff'}; A('POST','/api/admin/people/login.php',b); A('DELETE','/api/admin/people/login.php',{'person_id':p}); r=A('POST','/api/admin/people/login.php',b); return r[0]==201
@t('person rename syncs to student row')
def _():
    i,e=mk('student'); p=q1(f'select id from people where user_id={i}'); A('PUT','/api/admin/people/',{'id':int(p),'first_name':'Renamed'}); return q1(f'select first_name from students where user_id={i}')=='Renamed'
@t('student phone reaches person row')
def _():
    i,e=mk('student',phone='0911'); a=q1(f"select phone from people where user_id={i}"); A('PUT','/api/admin/users/',{'id':i,'phone':'0922'}); return a=='0911' and q1(f"select phone from people where user_id={i}")=='0922'
@t('CSV import creates person row')
def _():
    e=f'im{U}@t.t'; b='xx'; body=f'--{b}\r\nContent-Disposition: form-data; name="file"; filename="a.csv"\r\nContent-Type: text/csv\r\n\r\nfirst_name,last_name,email\nIm,Port,{e}\n\r\n--{b}--\r\n'.encode()
    r=A.o.open(urllib.request.Request(B+'/api/admin/import/students.php',data=body,headers={'Content-Type':f'multipart/form-data; boundary={b}','X-CSRF-Token':A.t})); return q1(f"select count(*) from students s join users u on u.id=s.user_id where u.email='{e}' and s.person_id is not null")=='1'
@t('user can change own password (non-admin)')
def _():
    i,e=mk('parent'); c=C(e,'pw123456'); r=c('POST','/api/auth/password.php',{'current_password':'pw123456','new_password':'fresh12345'}); return r[0]==200 and C(e,'fresh12345').login[0]==200
for n,p,b in [('subject','subjects',{'name':'Sub'+U}),('track','tracks',{'name':'Tr'+U}),('level','levels',{'track_id':int(TR),'name':'L'+U}),('class','classes',{'level_id':int(LV),'academic_year':'2099','name':'C'+U}),('term','terms',{'name':'T'+U,'academic_year':'2098','start_date':'2098-01-01','end_date':'2098-02-01'}),('department','departments',{'name':'Dept '+U}),('church','churches',{'name':'Ch'+U,'short_name':'c'+U,'slug':'c'+U})]:
    t(f'archive then re-add: {n}')(lambda p=p,b=b: readd(f'/api/admin/{p}/',b))
t('archive then re-add: department level')(lambda: readd('/api/admin/departments/levels.php',{'department_id':int(DP),'name':'Lv'+U}))
def stu():
    i,_=mk('student'); s=int(q1(f'select id from students where user_id={i}')); c=int(q1("select id from classes where is_archived=0 and academic_year<>'2099' limit 1")); assert A('POST','/api/admin/student-assignments/',{'student_id':s,'class_id':c})[0]==200; return i,s,c
@t('archive then re-add: payment')
def _():
    i,s,c=stu(); return readd('/api/admin/payments/',{'student_id':s,'term_id':int(TERM),'amount':100})
SB=int(q1('select id from subjects where is_archived=0 limit 1'))
def gb(s,c,sc=80): return {'student_id':s,'subject_id':SB,'class_id':c,'term_id':int(TERM),'score':sc}
@t('archive then re-add: grade')
def _(): i,s,c=stu(); return readd('/api/admin/grades/',gb(s,c))
@t('saving unchanged form returns ok (class, term, subject, level)')
def _():
    out=[]
    for p,tb,f in [('classes','classes','name'),('terms','academic_terms','name'),('subjects','subjects','name'),('levels','class_levels','name')]:
        i,n=q(f'select id,{f} from {tb} where is_archived=0 limit 1')[0]; out.append(A('PUT',f'/api/admin/{p}/',{'id':int(i),f:n})[0])
    print('   ',out); return set(out)=={200}
@t('blank grade refused')
def _(): i,s,c=stu(); return A('POST','/api/admin/grades/',gb(s,c,''))[0]==422
@t('admin grade needs enrolment')
def _(): i,_e=mk('student'); s=int(q1(f'select id from students where user_id={i}')); return A('POST','/api/admin/grades/',gb(s,int(q1('select id from classes limit 1'))))[0]==422
@t('teacher grade bounded to 0-100')
def _():
    T=C(*WHO['teacher']); k=T('GET','/api/teacher/classes/')[1]['data'][0]; s=q1(f"select a.student_id from student_class_assignments a join students s on s.id=a.student_id and s.is_archived=0 where a.class_id={k['class_id']} and a.is_archived=0 limit 1"); q(f"delete from grades where student_id={s} and subject_id={k['subject_id']} and term_id={TERM}")
    b={'student_id':int(s),'subject_id':int(k['subject_id']),'class_id':int(k['class_id']),'term_id':int(TERM)}
    a=[T('POST','/api/teacher/grades/',dict(b,score=x))[0] for x in (150,-5,'','abc')]; print('   ',a); return set(a)=={422}
@t('grade delete blocked in closed term')
def _():
    i,s,c=stu(); g=A('POST','/api/admin/grades/',gb(s,c))[1]['id']; q(f'update academic_terms set closed_at=now() where id={TERM}'); r=A('DELETE','/api/admin/grades/',{'id':g})[0]; q(f'update academic_terms set closed_at=null where id={TERM}'); return r==423
@t('payment create returns real id')
def _(): i,s,c=stu(); r=A('POST','/api/admin/payments/',{'student_id':s,'term_id':int(TERM),'amount':50}); return r[1].get('id',0)>0
@t('payment status follows the money')
def _(): i,s,c=stu(); r=A('POST','/api/admin/payments/',{'student_id':s,'term_id':int(TERM),'amount':500,'paid_amount':0,'status':'paid'}); return r[0]==422 or q1(f'select status from payments where student_id={s}')=='unpaid'
@t('paid cannot exceed amount')
def _(): i,s,c=stu(); return A('POST','/api/admin/payments/',{'student_id':s,'term_id':int(TERM),'amount':100,'paid_amount':900})[0]==422
@t('bulk billing skips archived students')
def _(): i,s,c=stu(); q(f'update students set is_archived=1 where id={s}'); A('POST','/api/admin/payments/generate.php',{'term_id':int(TERM),'amount':10}); return q1(f'select count(*) from payments where student_id={s}')=='0'
@t('bulk billing tells the parent')
def _():
    i,s,c=stu(); p=A('POST','/api/admin/parents/',{'email':f'p{U}@t.t','full_name':'P Q','student_ids':[s]})[1]['id']; A('POST','/api/admin/payments/generate.php',{'term_id':int(TERM),'amount':10}); return int(q1(f"select count(*) from notifications where target_type='user' and json_extract(target_payload,'$.user_id')={p}"))>0
CL=int(q1("select id from classes where is_archived=0 limit 1"))
@t('attendance refuses future and impossible dates')
def _():
    f=(D()+datetime.timedelta(days=40)).isoformat(); a=[A('POST','/api/admin/attendance/',{'context_type':'class','context_id':CL,'session_date':x})[0] for x in (f,'2026-02-31','junk')]; print('   ',a); return set(a)=={422}
@t('teacher attendance refuses future date')
def _():
    T=C(*WHO['teacher']); k=T('GET','/api/teacher/classes/')[1]['data'][0]['class_id']; f=(D()+datetime.timedelta(days=40)).isoformat(); r=T('GET',f'/api/teacher/attendance/?class_id={k}&date={D()}')[1]['roster']; return T('POST','/api/teacher/attendance/',{'class_id':k,'date':f,'records':[{'person_id':x['person_id'],'status':'present'} for x in r]})[0]==422
@t('attendance refuses person outside the class')
def _(): sid=A('POST','/api/admin/attendance/',{'context_type':'class','context_id':CL,'session_date':'2026-06-01'})[1]['id']; p=A('POST','/api/admin/people/',{'first_name':'O','last_name':'S'})[1]['id']; A('PUT','/api/admin/attendance/records.php',{'session_id':sid,'records':[{'person_id':p,'status':'present'}]}); return q1(f'select count(*) from attendance_records where person_id={p}')=='0'
@t('deleted attendance session keeps its marks')
def _():
    sid=A('POST','/api/admin/attendance/',{'context_type':'class','context_id':CL,'session_date':'2026-06-02'})[1]['id']; p=A('GET',f'/api/admin/attendance/records.php?session_id={sid}')[1]['roster'][0]['person_id']; A('PUT','/api/admin/attendance/records.php',{'session_id':sid,'records':[{'person_id':p,'status':'absent'}]}); A('DELETE','/api/admin/attendance/',{'id':sid}); return q1(f'select count(*) from attendance_records where session_id={sid}')=='1'
@t('ended member is off dept roster and head rights')
def _():
    i,e=mk('staff'); p=int(q1(f'select id from people where user_id={i}')); m=A('POST','/api/admin/departments/members.php',{'person_id':p,'department_id':int(DP),'is_head':1})[1]['id']; A('PUT','/api/admin/departments/members.php',{'id':m,'ended_at':'2026-01-01'})
    sid=A('POST','/api/admin/attendance/',{'context_type':'department','context_id':int(DP),'session_date':'2026-06-03'})[1]['id']; ro=A('GET',f'/api/admin/attendance/records.php?session_id={sid}')[1]['roster']; h=C(e,'pw123456')('GET','/api/staff/departments.php')[1]['data']; print('   on roster',p in [int(x['person_id']) for x in ro],'still head',bool(h)); return p not in [int(x['person_id']) for x in ro] and not h
@t('department nesting stays two levels')
def _():
    mkd=lambda n,**k:A('POST','/api/admin/departments/',dict(name=n+uuid.uuid4().hex[:5],**k))[1]['id']; a=mkd('a');b=mkd('b');mkd('c',parent_id=b); return A('PUT','/api/admin/departments/',{'id':b,'parent_id':a})[0]==422
@t('department name cannot be blank')
def _(): return A('PUT','/api/admin/departments/',{'id':int(DP),'name':'  '})[0]==422
@t('dashboard hides pending events')
def _(): q(f"insert into events(title,start_datetime,status) values('PEND{U}',now()+interval 1 hour,'pending')"); return not any(x['title']==f'PEND{U}' for x in A('GET','/api/admin/stats/')[1]['upcoming_events'])
@t('announcement can be edited')
def _(): i=A('POST','/api/admin/announcements/',{'title':'x','message':'y','target_type':'role','target_payload':{'role':'student'}})[1]['id']; return A('PUT','/api/admin/announcements/',{'id':i,'title':'z','message':'y'})[0]==200 and q1(f'select title from notifications where id={i}')=='z'
@t('announcement can expire')
def _():
    seen=lambda n: any(x['title']==n for x in C()('GET','/api/announcements/?limit=50')[1]['data'])
    for n,d in((f'old{U}','2020-01-01'),(f'new{U}',str(D()))): assert A('POST','/api/admin/announcements/',dict(title=n,message='m',target_type='role',target_payload={'role':'student'},is_public=1,expires_at=d))[0] in(200,201)
    inbox=C(*WHO['student'])('GET','/api/student/dashboard.php',raw=True)[1]
    return seen(f'new{U}') and not seen(f'old{U}') and f'old{U}' not in inbox
@t('blog feed hides author email name')
def _(): q("insert into blog_posts(title,content,author_user_id) select 'p','c',id from users where email='admin@local.test'"); return all(p.get('author')!='admin' for p in C()('GET','/api/posts/')[1]['data'])
@t('recurring event past until_date leaves public feed')
def _(): q(f"insert into events(title,start_datetime,is_recurring,status) values('REC{U}','2025-01-01 09:00:00',1,'approved')"); e=q1(f"select id from events where title='REC{U}'"); q(f"insert into event_recurrence_rules(event_id,freq,until_date) values({e},'weekly','2025-03-01')"); return not any(x['title']==f'REC{U}' for x in C()('GET','/api/events/?limit=50')[1]['data'])
@t('student CSV export neutralises formulas')
def _(): A('POST','/api/admin/users/',{'role':'student','email':f'f{U}@t.t','first_name':'=1+1','last_name':'Z'}); return ',=1+1' not in A('GET','/api/admin/export/students.php',raw=True)[1]
@t('setup endpoints are not public')
def _(): return C()('POST','/api/setup/demo_logins.php',{})[0]==404 and C()('POST','/api/setup/create_admin.php',{})[0]==404
@t('ten families on one connection can all register')
def _():
    c=C(); f=c('GET','/api/registrations/index.php')[1]['data'][0]; opt=lambda x:(lambda o:o.get('value') if isinstance(o,dict) else o)((x.get('options') or ['x'])[0])
    v=lambda x,n:{'phone':f'09{int(time.time()*10)%1000000:06d}{n:02d}','date':'2015-01-01','select':opt(x),'number':'5','email':'a@t.t'}.get(x.get('field_type') or x.get('type'),f'Name {n}')
    codes=[c('POST','/api/registrations/submit.php',{'form_id':f['id'],'answers':{str(x['id']):v(x,n) for x in f['fields']}}) for n in range(10)]
    assert all(r[0] in(200,201) for r in codes),codes[0]; return True
@t('calendar gives Fasika 2015-2020 and its fast on the published dates')
def _():
    P=C(); want={2015:(8,8,'2023-04-16'),2016:(8,27,'2024-05-05'),2017:(8,12,'2025-04-20'),2018:(8,4,'2026-04-12'),2019:(8,24,'2027-05-02'),2020:(8,8,'2028-04-16')}
    for y,(m,d,g) in want.items():
        days=P('GET',f'/api/calendar/index.php?year={y}&month={m}')[1]['data']['days']; x=days[d-1]; eve=days[d-2]
        if x['date']!=g or not any('Fasika' in f['name'] for f in x['feasts']) or x['fast'] or eve['fast']['id']!='abiy' or eve['fast']['day']!=55: return False
    return True
@t('calendar covers whole years without gaps, Genna is always 7 January')
def _():
    P=C(); last=None
    for y in (2015,2016):
        for m in range(1,14):
            for d in P('GET',f'/api/calendar/index.php?year={y}&month={m}')[1]['data']['days']:
                g=datetime.date.fromisoformat(d['date'])
                if (last and (g-last).days!=1) or g.weekday()!=d['weekday']: return False
                if any('Genna' in f['name'] for f in d['feasts'])!=((g.month,g.day)==(1,7)): return False
                last=g
    return P('GET','/api/calendar/index.php?year=2019&month=14')[0]==422
@t('feast dates cannot be typed over, own days can, a day with no year repeats')
def _():
    H='/api/admin/holidays/index.php'; f=next(h for h in A('GET',H)[1]['data'] if h['rule']=='fasika')
    A('PUT',H,{'id':f['id'],'holiday_date':'2020-01-01'}); g=next(h for h in A('GET',H)[1]['data'] if h['id']==f['id'])
    bad=A('POST',H,{'name':'X','holiday_date':'2026-02-31'}); own=A('POST',H,{'name':'Own '+U,'holiday_date':'2020-01-07','is_recurring_annually':1}); i=own[1]['id']
    n=next(h for h in A('GET',H)[1]['data'] if h['id']==i)['next_date']; A('DELETE',H,{'id':i})
    return g['next_date']==f['next_date'] and g['holiday_date'] is None and bad[0]==422 and n>=str(D())
@t('an archived feast can be brought back with its rule')
def _():
    H='/api/admin/holidays/index.php'; ids=lambda:{h['id']:h['rule'] for h in A('GET',H)[1]['data']}; i=next(k for k,r in ids().items() if r=='rikbe_kahnat')
    A('DELETE',H,{'id':i}); gone=i not in ids(); A('PUT',H,{'id':i,'restore':1}); return gone and ids().get(i)=='rikbe_kahnat'
@t('13 grades, a new one shows on the home page, one with classes cannot be archived')
def _():
    L='/api/admin/levels/'; tr=q1("select id from education_tracks where name='Sunday School Curriculum' and is_archived=0"); n=int(q1(f"select count(*) from class_levels where track_id={tr} and is_archived=0"))
    i=A('POST',L,{'track_id':int(tr),'name':'Extra '+U,'sort_order':13})[1]['id']; on=f'Extra {U}' in C()('GET','/',raw=True)[1]
    gone=A('DELETE',L,{'id':i})[0]==200 and f'Extra {U}' not in C()('GET','/',raw=True)[1]
    return n==13 and on and gone and A('DELETE',L,{'id':int(q1('select level_id from classes where is_archived=0 limit 1'))})[0]==409
Q='/api/teacher/attendance/qr.php'; K='/api/checkin/'
def qr_class():
    """A fresh class with its own teacher and three students who can sign in."""
    tu,te=mk('teacher'); T=C(te,'pw123456'); tid=q1(f"select id from teachers where user_id={tu}")
    k=int(A('POST','/api/admin/classes/',{'level_id':int(LV),'name':'QR '+uuid.uuid4().hex[:6],'academic_year':'2019'})[1]['id'])
    q(f"insert into teacher_subject_assignments (teacher_id,class_id,subject_id,start_date) select {tid},{k},min(id),'2026-01-01' from subjects where is_archived=0")
    es=[]
    for _ in range(3):
        u,e=mk('student'); q(f"insert into student_class_assignments (student_id,class_id,assigned_at) select s.id,{k},'2026-01-01' from students s where s.user_id={u}"); es.append(e)
    return T,k,es
def marks(k): return sorted(x[0] for x in q(f"select r.status from attendance_records r join attendance_sessions s on s.id=r.session_id where s.context_type='class' and s.context_id={k} and s.is_archived=0"))
@t('QR: scan marks present, twice is once, late is late, finish marks the rest absent')
def _():
    T,k,es=qr_class(); d=T('POST',Q,{'type':'class','id':k,'action':'open'})[1]; c=C(es[0],'pw123456')
    a=c('POST',K,{'code':d['code']}); b=c('POST',K,{'code':d['code']}); assert (a[0],a[1]['result'],a[1]['new'],b[1]['new'])==(200,'present',True,False),(a,b)
    miss=sorted(x['status'] for x in T('GET',f'/api/teacher/attendance/?class_id={k}&date={D()}')[1]['roster']); assert miss==['absent','absent','present'],miss
    l=T('POST',Q,{'type':'class','id':k,'action':'late'})[1]; assert C(es[1],'pw123456')('POST',K,{'code':l['code']})[1]['result']=='late'
    f=T('POST',Q,{'type':'class','id':k,'action':'finish'})[1]; assert not f['open'] and f['code'] is None
    assert marks(k)==['absent','late','present'],marks(k)
    o=T('POST',Q,{'type':'class','id':k,'action':'open'})[1]; return C(es[2],'pw123456')('POST',K,{'code':o['code']})[1]['result']=='present'
@t('QR: a student who left the class is not listed, cannot scan and is not marked absent')
def _():
    T,k,es=qr_class(); q(f"update student_class_assignments a join students s on s.id=a.student_id join users u on u.id=s.user_id set a.ended_at='2026-02-01' where a.class_id={k} and u.email='{es[0]}'")
    d=T('POST',Q,{'type':'class','id':k,'action':'open'})[1]; x=C(es[0],'pw123456')('POST',K,{'code':d['code']})[1]['result']; T('POST',Q,{'type':'class','id':k,'action':'finish'})
    return x=='not_enrolled' and d['total']==2 and marks(k)==['absent','absent'] and len(T('GET',f'/api/teacher/attendance/?class_id={k}&date={D()}')[1]['roster'])==2
@t('QR: a scan before signing in is finished after signing in')
def _():
    T,k,es=qr_class(); d=T('POST',Q,{'type':'class','id':k,'action':'open'})[1]; c=C(); a=c('POST',K,{'code':d['code']}); assert a[0]==401 and a[1]['result']=='sign_in',a
    r=c('POST','/api/auth/login.php',{'email':es[0],'password':'pw123456'})[1]; c.t=r['csrf_token']; assert r['next']=='/checkin.php'
    return c('POST',K,{})[1]['result']=='present' and c('POST',K,{})[0]==410
@t('QR: old, made-up, closed and wrong-class codes, wrong roles and no CSRF are refused')
def _():
    import hashlib,hmac
    T,k,es=qr_class(); d=T('POST',Q,{'type':'class','id':k,'action':'open'})[1]; i=d['code'].split('.')[0]; sec=q1(f'select qr_secret from attendance_sessions where id={i}')
    old=i+'.'+hmac.new(sec.encode(),f'{i}|{int(time.time())//30-5}'.encode(),hashlib.sha256).hexdigest()[:20]; c=C(es[0],'pw123456')
    r=[c('POST',K,{'code':x})[0] for x in (old,i+'.'+'0'*20,'junk')]; out=C(*WHO['student'])('POST',K,{'code':d['code']}); par=C(*WHO['parent'])('POST',K,{'code':d['code']})
    n=C(es[0],'pw123456'); n.t='x'; csrf=n('POST',K,{'code':d['code']})[0]; other=C('teacher2@demo.gebriel','demo1234')('GET',f'{Q}?type=class&id={k}')[0]; stu=c('GET',f'{Q}?type=class&id={k}')[0]
    T('POST',Q,{'type':'class','id':k,'action':'cancel'}); shut=c('POST',K,{'code':d['code']})[0]; assert marks(k)==[]
    got=(r,out[1]['result'],par[1]['result'],csrf,other,stu,shut); print('   ',got); return got==([410]*3,'not_enrolled','not_student',403,403,403,410)
@t('QR: the mark a teacher made stays after a scan and after finish')
def _():
    T,k,es=qr_class(); p=int(q1(f"select s.person_id from students s join users u on u.id=s.user_id where u.email='{es[0]}'"))
    T('POST','/api/teacher/attendance/',{'class_id':k,'date':str(D()),'records':[{'person_id':p,'status':'excused'}]}); d=T('POST',Q,{'type':'class','id':k,'action':'open'})[1]
    a=C(es[0],'pw123456')('POST',K,{'code':d['code']})[1]; T('POST',Q,{'type':'class','id':k,'action':'finish'}); return a['result']=='excused' and not a['new'] and marks(k)==['absent','absent','excused']
@t('a weekly event shows on every week of the calendar month')
def _():
    s=D()-datetime.timedelta(days=70); e=A('POST','/api/admin/events/',{'title':'Wk '+U,'start_datetime':f'{s} 09:00:00','end_datetime':f'{s} 10:00:00','is_recurring':1,'recurrence':{'freq':'weekly','interval_num':1}}); assert e[0] in(200,201),e
    q("update events set status='approved' where title='Wk %s'"%U); days=C()('GET','/api/calendar/index.php')[1]['data']['days']
    hit=[d for d in days if any(x['title']=='Wk '+U for x in d['events'])]; q("update events set is_archived=1 where title='Wk %s'"%U)
    return len(hit)>=(4 if len(days)==30 else 0) and all(d['weekday']==s.weekday() for d in hit)
PHN=[0]
def phone():  # a fresh 9-digit number per test
    PHN[0]+=1; return '9'+str(int(U,16)%1000000).zfill(6)+str(PHN[0]).zfill(2)
def mkp(ph,pw='pw123456',first='Kid',role='student',**k):
    r=A('POST','/api/admin/users/',dict(role=role,first_name=first,last_name='Cd',phone=ph,password=pw,**k)); return r[0],(r[1] or {}).get('user_id')
def signin(login,pw='pw123456',**k): return C()('POST','/api/auth/login.php',dict(login=login,password=pw,**k))
@t('student without email signs in with the phone, in any format')
def _():
    n=phone(); assert mkp('0'+n)[0]==201
    return all(signin(x)[1].get('role')=='student' for x in('0'+n,'+251'+n,'251 '+n[:3]+' '+n[3:],n)) and signin('0'+n,'nope1234')[0]==401
@t('siblings on one phone: the password picks the child')
def _():
    n=phone(); a=mkp('0'+n,'first1234','Abel')[1]; b=mkp('+251 '+n,'second123','Beza')[1]; out=[]
    for pw,i in(('first1234',a),('second123',b)):
        c=C(); r=c('POST','/api/auth/login.php',{'login':n,'password':pw}); out.append(r[1].get('role')=='student' and 'choose' not in r[1])
    return all(out) and a!=b
@t('siblings with one password choose a name; a stranger id or wrong password gets nothing')
def _():
    n=phone(); a=mkp(n,first='Abel')[1]; b=mkp(n,first='Beza')[1]; other=mkp(phone())[1]; c=C()
    r=c('POST','/api/auth/login.php',{'login':n,'password':'pw123456'}); names=sorted(x['name'] for x in r[1].get('choose',[]))
    assert names==['Abel Cd','Beza Cd'] and 'role' not in r[1] and c('GET','/api/student/dashboard.php')[0] in(401,403)
    w=signin(n,'wrong1234'); assert w[0]==401 and 'Abel' not in json.dumps(w[1])
    return signin(n,user_id=other)[0]==401 and signin(n,'wrong1234',user_id=a)[0]==401 and signin(n,user_id=b)[1].get('role')=='student'
@t('an archived sibling is not offered at sign-in')
def _():
    n=phone(); a=mkp(n,first='Abel')[1]; mkp(n,first='Beza'); A('DELETE','/api/admin/users/',{'id':a}); r=signin(n); return r[0]==200 and r[1].get('role')=='student'
@t('edit a student who has no email; same name and phone is refused')
def _():
    n=phone(); i=mkp(n)[1]; r=A('PUT','/api/admin/users/',{'id':i,'email':'','first_name':'New','last_name':'Cd','phone':'0'+n}); return r[0]==200 and mkp(n,first='New')[0]==409 and q1(f'select email is null from users where id={i}')=='1'
@t('a student with no phone and no email still gets a record')
def _(): return mkp('',first='No'+U)[0]==201 and mkp('123',first='Bad'+U)[0]==422
@t('a parent or teacher needs a phone or an email, and an edit cannot remove both')
def _():
    n=phone(); assert mkp('',role='teacher')[0]==422 and A('POST','/api/admin/parents/',{'full_name':'P Q'})[0]==422
    r=A('POST','/api/admin/parents/',{'full_name':'P Q','phone':n,'password':'pw123456'}); i=r[1]['id']; p=int(q1(f'select id from people where user_id={i}'))
    return r[0]==201 and signin(n)[1].get('role')=='parent' and A('PUT','/api/admin/parents/',{'id':i,'email':'','full_name':'P R','phone':n})[0]==200 and A('PUT','/api/admin/parents/',{'id':i,'phone':''})[0]==422 and A('PUT','/api/admin/people/',{'id':p,'phone':''})[0]==422 and q1(f'select phone from people where id={p}')==n
@t('clearing a phone with null, or a role change, cannot break the sign-in rule')
def _():
    i=mkp(phone(),role='teacher')[1]; p=int(q1(f'select id from people where user_id={i}'))
    return A('PUT','/api/admin/users/',{'id':i,'phone':None})[0]==422 and A('PUT','/api/admin/people/login.php',{'person_id':p,'role':'admin'})[0]==422 and A('PUT','/api/admin/people/login.php',{'person_id':p,'role':'staff'})[0]==200
@t('an admin needs an email')
def _(): return mkp(phone(),role='admin')[0]==422
@t('grant a login with only the phone on record')
def _():
    n=phone(); p=A('POST','/api/admin/people/',{'first_name':'G','last_name':'T','phone':'0'+n})[1]['id']; r=A('POST','/api/admin/people/login.php',{'person_id':p,'role':'staff','password':'pw123456'}); x=A('POST','/api/admin/people/',{'first_name':'G','last_name':'U'})[1]['id']
    return r[0]==201 and signin(n)[1].get('role')=='staff' and A('POST','/api/admin/people/login.php',{'person_id':x,'role':'staff'})[0]==422
@t('CSV import without emails; importing the same file twice adds nobody')
def _():
    n=phone(); b='xx'; body=f'--{b}\r\nContent-Disposition: form-data; name="file"; filename="a.csv"\r\nContent-Type: text/csv\r\n\r\nfirst_name,last_name,phone\nCsv{U},One,0{n}\nCsv{U},Two,\n\r\n--{b}--\r\n'.encode()
    go=lambda: json.loads(A.o.open(urllib.request.Request(B+'/api/admin/import/students.php',data=body,headers={'Content-Type':f'multipart/form-data; boundary={b}','X-CSRF-Token':A.t})).read())
    x,y=go(),go(); return (x['created_count'],y['created_count'],y['skipped_count'])==(2,0,2) and signin(n,x['created'][0]['password'])[1].get('role')=='student'
@t('phone sign-in is slowed down after repeated failures, whatever the format')
def _():
    n=phone(); return any(signin(x,'bad')[0]==429 for x in ('0'+n,'+251'+n,n)*4)
class K2:
    """The phone app: a key header, no cookies kept, no CSRF token."""
    def __init__(s,key='none',cookie=''): s.key=key;s.cookie=cookie;s.seen=[]
    def __call__(s,m,p,b=None):
        h={'Content-Type':'application/json','X-App-Key':s.key}
        if s.cookie: h['Cookie']=s.cookie
        r=urllib.request.Request(B+p,method=m,data=None if b is None else json.dumps(b).encode(),headers=h)
        try: r=urllib.request.urlopen(r,timeout=30)
        except urllib.error.HTTPError as e: r=e
        s.seen.append(r.headers.get('Set-Cookie')); t=r.read().decode('utf8','replace')
        try: return r.status,json.loads(t)
        except Exception: return r.status,t
def app(login,pw='pw123456'):
    k=K2(); r=k('POST','/api/auth/login.php',{'login':login,'password':pw}); assert r[0]==200 and len(r[1].get('key',''))==64,r; k.key=r[1]['key']; return k
SD='/api/student/dashboard.php'; PW='/api/auth/password.php'; OUT='/api/auth/logout.php'
def alive(k,p=SD): return k('GET',p)[0]==200
@t('app: the key signs in, no cookie is ever sent, only a hash is stored')
def _():
    n=phone(); i=mkp(n)[1]; k=app(n); ok=alive(k) and k('GET','/api/auth/csrf.php')[1]['role']=='student'
    return ok and k.seen==[None]*3 and q1(f'select key_hash from app_keys where user_id={i}')!=k.key and K2()('GET',SD)[0] in(401,403)
@t('app: a write works with a key and no CSRF token; a cookie still needs the token')
def _():
    n=phone(); mkp(n); c=C(); c('POST','/api/auth/login.php',{'login':n,'password':'pw123456'}); c.t=''; b={'current_password':'pw123456','new_password':'pw1234567'}
    return c('POST',PW,b)[0]==403 and app(n)('POST',PW,b)[0]==200
@t('app: a made-up key is 401, and a cookie sent with a key is ignored')
def _():
    n=phone(); mkp(n); k=app(n); ck=''.join(f'{x.name}={x.value}' for h in A.o.handlers if hasattr(h,'cookiejar') for x in h.cookiejar); assert ck
    who=lambda key: K2(key,ck)('GET','/api/auth/csrf.php')
    bad=who('f'*64); return bad[0]==401 and bad[1]['code']=='key_ended' and who(k.key)[1]['role']=='student' and who('none')[1]['authenticated'] is False and K2('none',ck)('POST','/api/admin/tracks/',{'name':'No'+U})[0] in(401,403)
@t('app: own password change keeps this phone and ends the others')
def _():
    n=phone(); mkp(n); a,b=app(n),app(n); assert a('POST',PW,{'current_password':'pw123456','new_password':'newer12345'})[0]==200
    return alive(a) and b('GET',SD)[0]==401
@t('app: an admin password reset, archive or expiry ends the key, also after a restore')
def _():
    n=phone(); i=mkp(n)[1]; p=int(q1(f'select id from people where user_id={i}')); a=app(n); A('PUT','/api/admin/people/login.php',{'person_id':p,'password':'reset12345'}); r=[a('GET',SD)[0]]
    b=app(n,'reset12345'); A('DELETE','/api/admin/users/',{'id':i}); r.append(b('GET',SD)[0]); A('PUT','/api/admin/users/',{'id':i,'is_archived':0}); r.append(b('GET',SD)[0])
    c=app(n,'reset12345'); q(f'update app_keys set last_used_at=now()-interval 2 day where user_id={i}'); ok=alive(c) and q1(f'select last_used_at>now()-interval 1 hour from app_keys where user_id={i}')=='1'
    q(f'update app_keys set last_used_at=now()-interval 181 day where user_id={i}'); r.append(c('GET',SD)[0]); return ok and r==[401]*4
@t('app: a role change applies to a live key, and an admin never has one')
def _():
    i,e=mk('staff'); k=app(e); p=int(q1(f'select id from people where user_id={i}')); S='/api/staff/departments.php'; assert alive(k,S)
    A('PUT','/api/admin/people/login.php',{'person_id':p,'role':'parent'}); x=k('GET',S)[0]; A('PUT','/api/admin/people/login.php',{'person_id':p,'role':'admin'}); y=k('GET','/api/auth/csrf.php')[0]
    return x in(401,403) and y==401 and K2()('POST','/api/auth/login.php',{'login':WHO['admin'][0],'password':WHO['admin'][1]})[0]==403
@t('app: sign out this phone, then all phones; another account keeps its key')
def _():
    n,m=phone(),phone(); mkp(n); mkp(m); a,b,c,o=app(n),app(n),app(n),app(m); assert a('POST',OUT,{})[0]==200 and a('GET',SD)[0]==401 and alive(b)
    return b('POST',OUT,{'all_phones':True})[0]==200 and c('GET',SD)[0]==401 and alive(o)
@t('app: siblings on one phone choose a name; wrong passwords are slowed down')
def _():
    n=phone(); mkp(n,first='Abel'); i=mkp(n,first='Beza')[1]; k=K2(); r=k('POST','/api/auth/login.php',{'login':n,'password':'pw123456'})[1]; assert 'key' not in r and len(r['choose'])==2
    x=k('POST','/api/auth/login.php',{'login':n,'password':'pw123456','user_id':i})[1]; return x['name']=='Beza Cd' and len(x['key'])==64 and any(k('POST','/api/auth/login.php',{'login':f'app{U}@t.t','password':'bad'})[0]==429 for _ in range(10))
@t('student dashboard lists the subjects with their teacher, and departments')
def _():
    T,k,es=qr_class(); u=q1(f"select id from users where email='{es[0]}'"); q(f"insert into department_memberships (person_id,department_id) select id,{DP} from people where user_id={u}")
    d=C(es[0],'pw123456')('GET',SD)[1]; return len(d['subjects'])==1 and d['subjects'][0]['teacher']=='Ab Cd' and [x['id'] for x in d['departments']]==[int(DP)]
@t('app: the sign-in answer has a name even when only the student row has one')
def _(): return K2()('POST','/api/auth/login.php',{'login':WHO['student'][0],'password':WHO['student'][1]})[1]['name'].strip()!=''
@t('the website works before the key table exists')
def _():
    n=phone(); mkp(n); q('rename table app_keys to app_keys_off')
    try: c=C(); r=c('POST','/api/auth/login.php',{'login':n,'password':'pw123456'}); c.t=r[1]['csrf_token']; return C()('GET','/',raw=True)[0]==200 and c('GET',SD)[0]==200 and c('POST',OUT,{})[0]==200 and K2('f'*64)('GET',SD)[0]==500
    finally: q('rename table app_keys_off to app_keys')
print(f'\n{sum(R)} pass, {len(R)-sum(R)} fail')
sys.exit(0 if all(R) else 1)
