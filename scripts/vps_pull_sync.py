#!/usr/bin/env python3
import argparse
import posixpath
from pathlib import Path

import paramiko


DEFAULT_EXCLUDES = {
    ".git",
    "node_modules",
    "vendor",
    ".next",
    "storage/logs",
    "storage/framework/cache",
    "storage/framework/sessions",
    "storage/framework/views",
    "__pycache__",
}


def is_excluded(rel_path: str, extra_excludes: set[str]) -> bool:
    rel = rel_path.strip("/")
    if not rel:
        return False
    all_excludes = DEFAULT_EXCLUDES | extra_excludes
    for item in all_excludes:
        item = item.strip("/")
        if not item:
            continue
        if rel == item or rel.startswith(item + "/"):
            return True
    return False


def ensure_local_dir(path: Path) -> None:
    path.mkdir(parents=True, exist_ok=True)


def pull_tree(
    sftp: paramiko.SFTPClient,
    remote_root: str,
    local_root: Path,
    extra_excludes: set[str],
) -> tuple[int, int]:
    files = 0
    dirs = 0

    def _walk(remote_dir: str, local_dir: Path, rel_base: str) -> None:
        nonlocal files, dirs
        ensure_local_dir(local_dir)
        dirs += 1
        for entry in sftp.listdir_attr(remote_dir):
            name = entry.filename
            remote_path = posixpath.join(remote_dir, name)
            rel_path = f"{rel_base}/{name}" if rel_base else name
            if is_excluded(rel_path, extra_excludes):
                continue
            mode = entry.st_mode
            if mode & 0o170000 == 0o040000:
                _walk(remote_path, local_dir / name, rel_path)
            else:
                ensure_local_dir(local_dir)
                sftp.get(remote_path, str(local_dir / name))
                files += 1

    _walk(remote_root, local_root, "")
    return files, dirs


def main() -> int:
    parser = argparse.ArgumentParser(description="Pull code folders from VPS via SFTP")
    parser.add_argument("--host", required=True)
    parser.add_argument("--port", type=int, default=22)
    parser.add_argument("--user", required=True)
    parser.add_argument("--password", required=True)
    parser.add_argument("--local-base", default=".")
    parser.add_argument(
        "--map",
        action="append",
        required=True,
        help="Mapping remote_path:local_folder (can be repeated)",
    )
    parser.add_argument("--exclude", action="append", default=[], help="Extra exclude path prefix")
    args = parser.parse_args()

    mappings: list[tuple[str, Path]] = []
    for item in args.map:
        if ":" not in item:
            raise SystemExit(f"Invalid --map format: {item}. Use remote_path:local_folder")
        remote_path, local_folder = item.split(":", 1)
        remote_path = remote_path.strip()
        local_folder = local_folder.strip()
        if not remote_path or not local_folder:
            raise SystemExit(f"Invalid --map values: {item}")
        mappings.append((remote_path, Path(args.local_base).resolve() / local_folder))

    extra_excludes = {e.strip().strip("/") for e in args.exclude if e.strip()}
    transport = paramiko.Transport((args.host, args.port))
    try:
        transport.connect(username=args.user, password=args.password)
        sftp = paramiko.SFTPClient.from_transport(transport)
        total_files = 0
        total_dirs = 0
        for remote_path, local_path in mappings:
            print(f"[PULL] {remote_path} -> {local_path}")
            files, dirs = pull_tree(sftp, remote_path, local_path, extra_excludes)
            total_files += files
            total_dirs += dirs
            print(f"[DONE] files={files} dirs={dirs}")
        print(f"[TOTAL] files={total_files} dirs={total_dirs}")
        return 0
    finally:
        transport.close()


if __name__ == "__main__":
    raise SystemExit(main())
