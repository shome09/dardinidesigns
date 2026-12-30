"""Local-only HTTP tests: real auth/CSRF and render endpoint; no store/Teams calls."""
import base64, http.cookiejar, json, os, pathlib, socket, subprocess, tempfile, time, urllib.request, urllib.parse, urllib.error
root=pathlib.Path(os.environ.get('DARDINI_ADMIN_TEST_ROOT',pathlib.Path(__file__).resolve().parents[1])).resolve()
with tempfile.TemporaryDirectory(prefix='labels-http-') as tmp:
    router=pathlib.Path(tmp)/'router.php'
    router.write_text('''<?php
if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/fixture-login') {
 session_start(); $_SESSION=['admin_logged_in'=>true,'admin_auth_method'=>'azure_oidc','admin_ip_address'=>'127.0.0.1','admin_last_activity'=>time(),'sale_admin_csrf'=>'fixture']; session_write_close(); echo 'fixture'; return;
}
require '''+repr(str(root/'api/labels.php'))+''';''')
    sock=socket.socket();sock.bind(('127.0.0.1',0));port=sock.getsockname()[1];sock.close()
    server=subprocess.Popen(['php','-d','session.save_path='+tmp,'-S',f'127.0.0.1:{port}',str(router)],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,cwd=root)
    base=f'http://127.0.0.1:{port}'
    client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def call(path='/',data=None,method=None):
        request=urllib.request.Request(base+path,data=urllib.parse.urlencode(data).encode() if data is not None else None,method=method)
        try:
            with client.open(request,timeout=20) as r:return r.status,r.headers,r.read()
        except urllib.error.HTTPError as e:return e.code,e.headers,e.read()
    try:
        for _ in range(100):
            try:
                with socket.create_connection(('127.0.0.1',port),timeout=.1):break
            except OSError:time.sleep(.05)
        assert call()[0]==401
        call('/fixture-login')
        assert call(data={'action':'preview'})[0]==403
        assert call(method='DELETE')[0]==405
        design={'width':101.6,'height':50.8,'dpmm':8,'elements':[{'type':'text','value':'{{name}}','x':4,'y':4,'width':90,'size':4}]}
        data={'csrf_token':'fixture','action':'preview','payload':json.dumps({'design':design,'values':{'name':'Fixture'}})}
        code,headers,body=call(data=data);assert code==200,body
        result=json.loads(body);assert result['success'] and result['data']['image'].startswith('data:image/png;base64,')
        assert 'no-store' in headers['Cache-Control']
        data['action']='pdf';data['copies']=2
        code,headers,body=call(data=data);assert code==200 and body.startswith(b'%PDF-')
        data['copies']=101;assert call(data=data)[0]==400
        data['payload']='{bad';assert call(data=data)[0]==400
        print('HTTP authentication, CSRF, method validation, PNG/PDF, copies and malformed input passed.')
    finally:
        server.terminate();server.wait(timeout=10)
