#!/usr/bin/env python3
"""Runs every automated suite and prints a summary.
Prerequisites are listed in TESTING.md (the test server must already be running: tests/start_test_server.sh).
Usage:  python3 tests/run_all.py                 # main, demo-data, setup and JavaScript suites
        python3 tests/run_all.py --apache        # also the Apache suite (needs the project served at http://127.0.0.1/ojt-dtr/)
        python3 tests/run_all.py setup js        # only some suites: main, demo, setup, apache, js
"""
import json, os, subprocess, sys, tempfile
HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.environ.setdefault('OJT_TEST_OUT', tempfile.mkdtemp(prefix='ojt-tests-'))
suites = [('Main suite', [sys.executable, '-u', 'full.py'], 'results.json'),
          ('Demo-data verification', [sys.executable, '-u', 'demo_suite.py'], 'results_demo.json'),
          ('First-run setup', [sys.executable, '-u', 'setup_suite.py'], 'results_setup.json'),
          ('JavaScript (jsdom)', ['node', 'js_tests.js'], 'results_js.json')]
if '--apache' in sys.argv or 'apache' in sys.argv: suites.insert(3, ('Apache + mod_php', [sys.executable, '-u', 'apache_suite.py'], 'results_apache.json'))
picked = [a for a in sys.argv[1:] if not a.startswith('--')]
if picked: suites = [x for x in suites if any(k in x[0].lower() for k in picked)]
st = lambda x: x[2] if isinstance(x[2], str) else ('PASS' if x[2] else 'FAIL')
total = {'PASS': 0, 'FAIL': 0, 'SKIP': 0}
for name, cmd, res in suites:
    cwd = os.path.join(HERE, 'js') if cmd[0] == 'node' else HERE
    print(f'\n=== {name} ===', flush=True)
    p = subprocess.run(cmd, cwd=cwd, capture_output=True, text=True)
    for line in p.stdout.splitlines():
        if line.startswith(('FAIL', 'SKIP')): print(line)
    try: r = json.load(open(os.path.join(OUT, res)))
    except Exception: print('  suite did not finish:', p.stderr[-400:]); total['FAIL'] += 1; continue
    c = {k: sum(1 for x in r if st(x) == k) for k in total}
    for k in total: total[k] += c[k]
    print(f"  {len(r)} checks: {c['PASS']} passed, {c['FAIL']} failed, {c['SKIP']} skipped")
print(f"\nTOTAL: {sum(total.values())} checks: {total['PASS']} passed, {total['FAIL']} failed, {total['SKIP']} skipped")
sys.exit(1 if total['FAIL'] else 0)
