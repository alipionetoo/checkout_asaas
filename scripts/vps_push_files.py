#!/usr/bin/env python3
import argparse
from pathlib import Path

import paramiko


def main() -> int:
    parser = argparse.ArgumentParser(description="Push selected local files to VPS via SFTP")
    parser.add_argument("--host", required=True)
    parser.add_argument("--port", type=int, default=22)
    parser.add_argument("--user", required=True)
    parser.add_argument("--password", required=True)
    parser.add_argument("--map", action="append", required=True, help="local_path|remote_path")
    args = parser.parse_args()

    pairs: list[tuple[Path, str]] = []
    for item in args.map:
        if "|" not in item:
            raise SystemExit(f"Invalid --map format: {item}")
        local, remote = item.split("|", 1)
        local_path = Path(local).resolve()
        if not local_path.exists() or not local_path.is_file():
            raise SystemExit(f"Local file missing: {local_path}")
        pairs.append((local_path, remote))

    transport = paramiko.Transport((args.host, args.port))
    try:
        transport.connect(username=args.user, password=args.password)
        sftp = paramiko.SFTPClient.from_transport(transport)
        for local_path, remote_path in pairs:
            print(f"[PUT] {local_path} -> {remote_path}")
            sftp.put(str(local_path), remote_path)
        print(f"[DONE] files={len(pairs)}")
        return 0
    finally:
        transport.close()


if __name__ == "__main__":
    raise SystemExit(main())
