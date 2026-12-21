import sys,csv
def rd(p): return {r['golden']:r for r in csv.DictReader(open(p),delimiter='\t')}
a=rd(sys.argv[1]);b=rd(sys.argv[2])
for k in a:
    x,y=a[k],b[k]
    cols=['worst_gap','regions_over_2px','differing_cells','ink_mismatches','one_sided_regions']
    if any(x[c]!=y[c] for c in cols):
        w=y['differing_cells']>x['differing_cells'] if False else None
        d=[int(y[c])-int(x[c]) for c in cols]
        print('%-34s'%k,' '.join('%s %s>%s'%(c[:6],x[c],y[c]) for c in cols), 'WORSE' if (d[1]>0 or d[2]>0 or d[4]>0) else '')
