# Regenerate the images: python docs/diagrams.py  (needs Graphviz)
import subprocess, pathlib
C = {'b':'#dbeafe','g':'#dcfce7','y':'#fef9c3','r':'#fee2e2','p':'#f3e8ff'}
def draw(name, title, nodes, edges, lr=True):
    s = f'digraph G {{ rankdir={"LR" if lr else "TB"}; dpi=130; label="{title}"; labelloc=t; fontsize=18; fontname="Helvetica"; nodesep=0.4; node [shape=box,style="rounded,filled",fontname="Helvetica",margin="0.2,0.1"]; edge [fontname="Helvetica",fontsize=10,color="#475569"];\n'
    for n,(label,c) in nodes.items(): s += f'{n} [label="{label}",fillcolor="{C[c]}"];\n'
    for a,b,l in edges: s += f'{a} -> {b} [label=" {l}"];\n'
    subprocess.run(['dot','-Tpng','-o',str(pathlib.Path(__file__).parent/f'{name}.png')], input=s+'}', text=True, check=True)

draw('1-architecture','System architecture (Redis Streams)', dict(
 u=('Client','b'), api=('Laravel API','b'), db=('PostgreSQL\\nalerts + outbox','g'), w=('Outbox worker','y'),
 r=('Redis\\nSorted Sets','r'), sim=('Price simulator','p'), s=('Redis Streams\\nprices / triggers','r'), e=('Matching engine','y'), n=('Notifier','y')),
 [('u','api','POST /api/alerts'),('api','db','1 transaction'),('db','w','poll'),('w','r','ZADD'),('sim','s','prices'),('s','e','XREAD'),('e','r','ZRANGEBYSCORE'),('e','s','triggers'),('s','n',''),('n','db','UPDATE if active'),('n','u','notify (mock)')])
draw('2-kafka','Bonus architecture (Kafka)', dict(
 sim=('Price simulator','p'), tp=('topic: prices\\n12 partitions, key = symbol','r'), e=('Engines\\nconsumer group','y'), tt=('topic: alerts.triggered','r'), n=('Notification service','y'),
 db=('PostgreSQL\\nalerts + outbox','g'), o=('Outbox relay','y'), tc=('topic: alerts.created','r'), c=('Cache consumer','y'), rd=('Redis','g'), d=('alerts.dlq','p')),
 [('sim','tp',''),('tp','e',''),('e','tt','trigger'),('tt','n',''),('n','db','idempotent update'),('db','o','poll'),('o','tc',''),('tc','c',''),('c','rd','ZADD'),('e','rd','lookup'),('e','d','after 5 failures'),('n','d','after 5 failures')])
draw('3-outbox','T1: Transactional Outbox', dict(a=('POST alert','b'), t=('ONE transaction\\nalerts + outbox','g'), ok=('201 Created','b'), w=('Worker','y'), q=('Redis up?','p'), y=('ZADD, mark processed','g'), no=('Rollback, retry in 1s','r')),
 [('a','t',''),('t','ok','immediately'),('t','w','later'),('w','q',''),('q','y','yes'),('q','no','no'),('no','w','')], False)
draw('4-sorted-set','T2: full scan vs Sorted Set', dict(p=('New price = 190','p'), h=('Hash: read ALL 100,000 alerts','r'), z=('Sorted Set: ZRANGEBYSCORE -inf 190','g'), s=('slow, engine saturated','r'), f=('only matching alerts','g')),
 [('p','h','naive'),('p','z','fixed'),('h','s',''),('z','f','')], False)
draw('5-idempotency','T3: exactly one notification', dict(ev=('Trigger event\\n(may arrive twice)','p'), u=("UPDATE ... WHERE status='active'",'g'), q=('Rows changed?','y'), s=('Send notification','g'), i=('Ignore duplicate','r')),
 [('ev','u',''),('u','q',''),('q','s','1'),('q','i','0')], False)
draw('6-how-to-run','How to run', dict(a=('1. Start Docker Desktop','b'), b=('2. docker compose up -d --build','g'), c=('3. POST an alert','y'), d=('4. docker compose logs -f engine','p'), e=('5. Run the failure tests','r')),
 [('a','b',''),('b','c',''),('c','d',''),('d','e','')], False)
