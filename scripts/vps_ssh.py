import argparse
import sys

import paramiko


def safe_print(text: str) -> None:
  enc = getattr(sys.stdout, "encoding", None) or "utf-8"
  sys.stdout.write(text.encode(enc, errors="replace").decode(enc, errors="replace") + "\n")


def run_ssh_command(host: str, port: int, username: str, password: str, command: str, timeout: int) -> int:
  client = paramiko.SSHClient()
  client.set_missing_host_key_policy(paramiko.AutoAddPolicy())

  try:
    client.connect(
      hostname=host,
      port=port,
      username=username,
      password=password,
      look_for_keys=False,
      allow_agent=False,
      timeout=timeout,
      banner_timeout=timeout,
      auth_timeout=timeout,
    )

    stdin, stdout, stderr = client.exec_command(command, timeout=timeout)
    out = stdout.read().decode("utf-8", errors="replace")
    err = stderr.read().decode("utf-8", errors="replace")
    code = stdout.channel.recv_exit_status()

    if out:
      safe_print("[STDOUT]")
      safe_print(out.rstrip())
    if err:
      safe_print("[STDERR]")
      safe_print(err.rstrip())

    safe_print(f"[EXIT_CODE] {code}")
    return code

  except Exception as exc:
    safe_print(f"SSH error: {exc}")
    return 1
  finally:
    client.close()


def main() -> int:
  parser = argparse.ArgumentParser(description="Execute command on VPS over SSH")
  parser.add_argument("--host", required=True)
  parser.add_argument("--port", type=int, default=22)
  parser.add_argument("--user", required=True)
  parser.add_argument("--password", required=True)
  parser.add_argument("--cmd", required=True)
  parser.add_argument("--timeout", type=int, default=20)

  args = parser.parse_args()
  return run_ssh_command(args.host, args.port, args.user, args.password, args.cmd, args.timeout)


if __name__ == "__main__":
  raise SystemExit(main())
