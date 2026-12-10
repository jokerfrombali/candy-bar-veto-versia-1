import sys,re
from html.parser import HTMLParser
VOID={'img','br','hr','input','meta','link','source','path','use','circle','rect','line','polygon'}
class P(HTMLParser):
    def __init__(s):
        super().__init__(); s.out=[]; s.d=0; s.skip=0; s.prevsig=[{}]
    def handle_starttag(s,t,a):
        if s.skip:
            if t==s.skiptag: s.skip+=1
            return
        a=dict(a)
        if t in('script','style','svg','noscript'):
            s.out.append('  '*s.d+f'<{t}/>'); 
            s.skip=1; s.skiptag=t
            return
        attrs=' '.join(f'{k}="{(v or "")[:60]}"' for k,v in a.items() if k in('class','href','id','src','alt','type','name','placeholder','aria-label','itemprop'))
        sig=t+a.get('class','')
        if not s.prevsig: s.prevsig=[{}]
        cnt=s.prevsig[-1].get(sig,0); s.prevsig[-1][sig]=cnt+1
        mute = cnt>=2
        if not mute: s.out.append('  '*s.d+f'<{t} {attrs}>')
        elif cnt==2: s.out.append('  '*s.d+f'... (more {sig})')
        if t not in VOID:
            s.d+=1; s.prevsig.append({'_mute':mute or s.prevsig[-1].get('_mute',False)})
    def handle_endtag(s,t):
        if s.skip:
            if t==s.skiptag: s.skip-=1
            return
        if t in VOID or len(s.prevsig)<=1: return
        s.d-=1; s.prevsig.pop()
    def handle_data(s,d):
        if s.skip or s.prevsig[-1].get('_mute'): return
        d=d.strip()
        if d: s.out.append('  '*s.d+'"'+d[:90]+'"')
    def keep(s):
        return [l for l in s.out]
h=open(sys.argv[1]).read()
sel=sys.argv[2] if len(sys.argv)>2 else None
p=P(); p.feed(re.search(r'<body[^>]*>(.*)</body>',h,re.S).group(1))
out=p.out
# drop muted lines (inside muted parents)
print('\n'.join(out))
