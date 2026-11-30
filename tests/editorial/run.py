#!/usr/bin/env python3
"""Runs only isolated tests. Pass --sql for disposable PostgreSQL and MariaDB."""
import argparse,json,pathlib,subprocess,sys
parser=argparse.ArgumentParser();parser.add_argument('--blade',required=True);parser.add_argument('--sql',action='store_true');parser.add_argument('--output');args=parser.parse_args()
root=pathlib.Path(__file__).resolve().parents[2]
commands=[['php','tests/editorial/service_test.php'],['php','tests/editorial/api_test.php'],['php','tests/editorial/page_metadata_test.php'],['php','tests/editorial/home_publication_date_test.php'],['php','tests/editorial/catalog_test.php'],['php','tests/editorial/mcp_test.php'],['php','tests/editorial/pages_only_mcp_test.php'],['php','tests/editorial/panel_permissions_test.php'],['php','tests/editorial/concurrency_test.php'],['php','tests/editorial/freenet_acceptance_test.php'],['php','tests/editorial/render_test.php',args.blade],['php','tests/editorial/template_lint.php',args.blade],['python3','tests/mcp/http_test.py']]
commands += [['php',str(p)]+([args.blade] if p.name=='views_test.php' else []) for p in sorted(pathlib.Path(root/'tests/mcp').glob('*_test.php')) if p.name!='shared_state_pg_test.php']
if args.sql:commands += [['python3','tests/editorial/postgres_test.py'],['python3','tests/editorial/mariadb_test.py']]
results=[]
for command in commands:
    run=subprocess.run(command,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,text=True)
    results.append({'command':command,'exit':run.returncode,'output':run.stdout});print(('PASS' if run.returncode==0 else 'FAIL')+' '+' '.join(command),flush=True)
    if run.returncode:print(run.stdout,flush=True)
if args.output:pathlib.Path(args.output).write_text(json.dumps(results,ensure_ascii=False,indent=2)+'\n')
failed=sum(r['exit']!=0 for r in results);print(f'{len(results)-failed}/{len(results)} suites passed. No production bootstrap or database used.')
sys.exit(bool(failed))
