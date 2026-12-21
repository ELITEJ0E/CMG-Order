import collections, glob, json, os, sys
from datetime import datetime

since = datetime.fromisoformat(sys.argv[1] if len(sys.argv) > 1 else '2026-12-15T06:00+08:00')
keys = ('input_tokens', 'output_tokens', 'cache_read_input_tokens', 'cache_creation_input_tokens')
totals, seen = collections.defaultdict(collections.Counter), set()
home = os.path.expanduser('~')
for path in glob.glob(home + '/.claude*/projects/*genie-suite-pos*/**/*.jsonl', recursive=True):
    profile = os.path.relpath(path, home).split(os.sep)[0]
    for line in open(path, errors='ignore'):
        try:
            entry = json.loads(line)
            message, usage = entry['message'], entry['message']['usage']
            when = datetime.fromisoformat(entry['timestamp'].replace('Z', '+00:00'))
            if when < since or message['id'] in seen:
                continue
        except (ValueError, KeyError, TypeError):
            continue
        seen.add(message['id'])
        for key in keys:
            totals[profile, message.get('model')][key] += usage.get(key) or 0

print('since', since.isoformat())
for (profile, model), count in sorted(totals.items(), key=str):
    print('%-18s %-20s in=%.2fM out=%.2fM cache_read=%.1fM cache_write=%.1fM'
          % ((profile, model) + tuple(count[key] / 1e6 for key in keys)))
