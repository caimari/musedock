#!/usr/bin/env python3
"""Disposable PostgreSQL cluster, private UNIX socket, no production configuration."""
import os,pathlib,pwd,subprocess,tempfile
root=pathlib.Path(__file__).resolve().parents[2]
pg=pathlib.Path(os.environ.get('PG_BIN','/usr/lib/postgresql/16/bin'))
with tempfile.TemporaryDirectory(prefix='editorial-pg-') as temp:
    data=temp+'/data'; user=pwd.getpwuid(os.getuid()).pw_name
    subprocess.run([str(pg/'initdb'),'-D',data,'-A','trust','--no-locale','-E','UTF8'],stdout=subprocess.DEVNULL,check=True)
    subprocess.run([str(pg/'pg_ctl'),'-D',data,'-l',temp+'/log','-o',"-k "+temp+" -c listen_addresses=''",'-w','start'],stdout=subprocess.DEVNULL,check=True)
    try:
        subprocess.run([str(pg/'createdb'),'-h',temp,'editorial_test'],check=True)
        env=os.environ.copy();env['MCP_TEST_PG_DSN']='pgsql:host='+temp+';dbname=editorial_test';env['MCP_TEST_PG_USER']=user
        subprocess.run(['php',str(root/'tests/editorial/service_test.php')],env=env,check=True,cwd=root)
        print('PASS: editorial PostgreSQL migration repeated, tenant triggers and service suite; disposable database only.')
    finally:
        subprocess.run([str(pg/'pg_ctl'),'-D',data,'-w','stop'],stdout=subprocess.DEVNULL,check=True)
