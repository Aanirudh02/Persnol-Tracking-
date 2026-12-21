"""
ExpenseHub demo app for the LinkedIn recording. Run it yourself; nothing in the project calls it.

What it does, in order, and only on a NEW SQLite file whose name starts with "expensehub-demo":
  1. refuses if the config is cached, the front end is not built, or the file already exists;
  2. starts every artisan call with DB_CONNECTION=sqlite, DB_DATABASE=<that file>, DB_URL='' and DB_HOST='',
     so your .env database (local MySQL or Supabase) is never used, and checks that artisan really points
     at the file before it writes anything;
  3. php artisan migrate:fresh --seed on that file, with a fictional admin (ADMIN_* values below);
  4. demo/linkedin/seed-demo-data.php (fictional records, about three months);
  5. serves the app at http://127.0.0.1:<port> until you press Ctrl+C.

    python demo/linkedin/run_demo_app.py                     # new demo database, then serve
    python demo/linkedin/run_demo_app.py --serve-only        # serve the demo database made earlier
    python demo/linkedin/run_demo_app.py --db D:/x/expensehub-demo-2.sqlite --port 8010

Sign in with the DEMO_EMAIL and DEMO_PASSWORD below. To remove everything: stop it and delete the file.
"""

import argparse
import os
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
DEMO_EMAIL = 'arjun.demo@example.com'
DEMO_PASSWORD = 'expensehub-demo-only'
CONFIRM = 'write-demo-data-to-throwaway-sqlite'
DEFAULT_DB = Path(tempfile.gettempdir()) / 'expensehub-demo' / 'expensehub-demo.sqlite'


def demo_env(database: Path) -> dict:
    return {
        **os.environ,
        'APP_NAME': 'LifeTracker',
        'APP_ENV': 'local',
        'APP_DEBUG': 'false',
        'DB_CONNECTION': 'sqlite',
        'DB_DATABASE': str(database),
        'DB_URL': '',
        'DB_HOST': '',
        'SESSION_DRIVER': 'file',
        'CACHE_STORE': 'array',
        'QUEUE_CONNECTION': 'sync',
        'MAIL_MAILER': 'array',
        'ADMIN_NAME': 'Arjun Mehta',
        'ADMIN_EMAIL': DEMO_EMAIL,
        'ADMIN_PASSWORD': DEMO_PASSWORD,
        'ADMIN_PHONE': '0000000000',
        'EXPENSEHUB_DEMO_CONFIRM': CONFIRM,
    }


def artisan(env: dict, *args: str) -> str:
    result = subprocess.run(['php', 'artisan', *args], cwd=ROOT, env=env, capture_output=True, text=True, timeout=600)
    if result.returncode != 0:
        sys.exit(f'artisan {" ".join(args)} failed:\n{result.stdout}\n{result.stderr}')
    return result.stdout


def check_points_at(env: dict, database: Path) -> None:
    seen = artisan(env, 'tinker', '--execute', 'echo DB::connection()->getDriverName()."|".DB::connection()->getDatabaseName();').strip().splitlines()[-1]
    if seen != f'sqlite|{database}':
        sys.exit(f'Refusing: artisan points at {seen!r}, not the demo SQLite file {database}.')


def main() -> None:
    parser = argparse.ArgumentParser(description='Throwaway ExpenseHub demo database and server.')
    parser.add_argument('--db', type=Path, default=DEFAULT_DB)
    parser.add_argument('--port', type=int, default=8000)
    parser.add_argument('--serve-only', action='store_true')
    parser.add_argument('--with-people', action='store_true', help='also add the two fictional sign-ins for the roles stills')
    options = parser.parse_args()
    database = options.db.resolve()

    if not database.name.startswith('expensehub-demo') or database.suffix != '.sqlite':
        sys.exit('The demo database must be a file named expensehub-demo*.sqlite.')
    if (ROOT / 'bootstrap/cache/config.php').exists():
        sys.exit('Config is cached (bootstrap/cache/config.php): it would ignore the demo database. Run php artisan config:clear first.')
    if not (ROOT / 'public/build/manifest.json').exists():
        sys.exit('Run npm run build first.')

    env = demo_env(database)

    if options.serve_only:
        if not database.exists():
            sys.exit(f'No demo database at {database}. Run without --serve-only first.')
        check_points_at(env, database)
    else:
        if database.exists():
            sys.exit(f'{database} already exists. Delete it, or use --serve-only to show it again.')
        database.parent.mkdir(parents=True, exist_ok=True)
        database.touch()
        check_points_at(env, database)
        print('Creating the tables in the demo database...')
        artisan(env, 'migrate:fresh', '--seed', '--force', '--database=sqlite')
        print('Writing the fictional demo records...')
        print(artisan(env, 'tinker', '--execute', 'require "demo/linkedin/seed-demo-data.php";'))
        print(artisan(env, 'tinker', '--execute', 'require "demo/linkedin/seed-demo-extras.php";'))
        if options.with_people:
            # Only for the 16b-access stills: with more people every page shows a "Records of" picker
            print(artisan(env, 'tinker', '--execute', 'require "demo/linkedin/seed-demo-people.php";'))

    url = f'http://127.0.0.1:{options.port}'
    print(f'\nLifeTracker demo: {url}\nSign in: {DEMO_EMAIL} / {DEMO_PASSWORD}\nDatabase: {database}\nCtrl+C to stop.\n')
    server = ROOT / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
    try:
        subprocess.run(['php', '-S', f'127.0.0.1:{options.port}', str(server)], cwd=ROOT / 'public', env=env)
    except KeyboardInterrupt:
        pass


if __name__ == '__main__':
    main()
