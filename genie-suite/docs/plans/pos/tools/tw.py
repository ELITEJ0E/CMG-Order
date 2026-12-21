import sys,os,csv
from PIL import Image
import numpy as np
from scipy import ndimage
sys.path.insert(0,'/Users/bx.chiew/dev/work/genie-suite-pos/docs/plans/pos/tools')
REF='/Users/bx.chiew/dev/work/genie-suite-pos/docs/plans/pos/reference/screens/'
col=np.array([236,239,246])
def boxes(p):
    a=np.array(Image.open(p).convert('RGB')).astype(int)
    m=(abs(a-col).sum(2)<=3)
    m=ndimage.binary_opening(m,structure=np.ones((9,9)))
    lab,k=ndimage.label(ndimage.binary_closing(m,iterations=1))
    out=[]
    for s in ndimage.find_objects(lab):
        w=s[1].stop-s[1].start;h=s[0].stop-s[0].start
        if 28<=h<=56 and 50<=w<=260: out.append((s[0].start,s[1].start,w))
    return out
rows=list(csv.DictReader(open('/tmp/p2/before.tsv'),delimiter='\t'))
A,B=sys.argv[1],sys.argv[2]
for r in rows:
    g=r['golden'];ref=REF+r['reference']
    R=boxes(ref);a=boxes(f'/tmp/p2/{A}/{g}.png');b=boxes(f'/tmp/p2/{B}/{g}.png')
    if a==b: continue
    def score(x):
        # match by y(top) within 3 and compare widths
        tot=0;n=0
        for (y,xx,w) in R:
            c=[q for q in x if abs(q[0]-y)<=3]
            if c:
                q=min(c,key=lambda q:abs(q[1]-xx)); tot+=abs(q[2]-w); n+=1
        return tot,n
    print('%-30s R%s  %s%s  %s%s'%(g,[w for _,_,w in R],A,[w for _,_,w in a],B,[w for _,_,w in b]), score(a),score(b))
