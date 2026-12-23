"""Build verified deployment ZIPs from existing environment copies, never live hosts."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parent
OMIT_DIRS = {"__MACOSX", ".git", ".idea", ".vscode", "node_modules", "uploads",
             "logs", "cache", "caches", "backups", "db_dump", "tests"}
PRIVATE_FILES = {"config.ini", ".user.ini", "wp_media_config.php", "wc_sales_config.php"}


def included(relative):
    if set(relative.parts) & OMIT_DIRS:
        return False
    name = relative.name
    if name in {".DS_Store", "Thumbs.db"} or name in PRIVATE_FILES:
        return False
    if name.startswith(".env") and name != ".env.example":
        return False
    if relative.parts[0] == "assets" and relative.as_posix() != "assets/invoice-emblem.svg":
        return False
    if re.search(r"\.(?:zip|log|tmp|bak|backup|db|sqlite\d*)$|\.bak\.", name, re.I):
        return False
    return not (relative.suffix == ".sql" and re.match(r"u\d+_", name))


def source_files(source):
    result = {}
    for path in sorted(source.rglob("*")):
        if not path.is_file() or path.is_symlink():
            continue
        if not path.resolve().is_relative_to(source.resolve()):
            raise ValueError("Package source escapes app directory: " + str(path))
        relative = path.relative_to(source)
        if included(relative):
            data = path.read_bytes()
            if re.search(rb"(?:ck_|cs_)[a-fA-F0-9]{25,}|gh[pousr]_[A-Za-z0-9]{20,}|-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----", data):
                raise ValueError("Credential pattern in candidate file: " + str(path))
            result[relative.as_posix()] = hashlib.sha256(data).hexdigest()
    if not result:
        raise ValueError("No deployment files in " + str(source))
    return result


def verify(archive, source, expected):
    if source_files(source) != expected:
        raise ValueError("Source changed during packaging: " + str(source))
    with zipfile.ZipFile(archive) as bundle:
        names = bundle.namelist()
        wanted = {source.name + "/" + name for name in expected}
        if len(names) != len(wanted) or set(names) != wanted:
            raise ValueError("Archive membership mismatch: " + str(archive))
        if bundle.testzip() is not None:
            raise ValueError("Archive CRC check failed: " + str(archive))
        for name, digest in expected.items():
            if hashlib.sha256(bundle.read(source.name + "/" + name)).hexdigest() != digest:
                raise ValueError("Archive content mismatch: " + name)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--app", choices=["admin", "sales"], action="append", required=True)
    parser.add_argument("--verify-only", action="store_true")
    args = parser.parse_args()
    staged = []
    results = []
    try:
        for environment in ["sbx", "prod"]:
            for app in dict.fromkeys(args.app):
                source = ROOT / environment / app
                archive = source.parent / (app + ".zip")
                if not source.is_dir() or source.is_symlink():
                    raise ValueError("Existing environment directory required: " + str(source))
                expected = source_files(source)
                if args.verify_only:
                    verify(archive, source, expected)
                else:
                    with tempfile.NamedTemporaryFile(prefix="." + app + "-package-", suffix=".zip", dir=source.parent, delete=False) as temporary:
                        candidate = Path(temporary.name)
                    staged.append((candidate, archive, source, expected))
                    with zipfile.ZipFile(candidate, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as bundle:
                        for name in expected:
                            bundle.write(source / name, app + "/" + name)
                    verify(candidate, source, expected)
        # All candidates pass before any existing ZIP is replaced. Each replacement is atomic.
        for candidate, archive, source, expected in staged:
            verify(candidate, source, expected)
            candidate.replace(archive)
        for environment in ["sbx", "prod"]:
            for app in dict.fromkeys(args.app):
                source = ROOT / environment / app
                archive = source.parent / (app + ".zip")
                expected = source_files(source)
                verify(archive, source, expected)
                results.append({"path": str(archive.relative_to(ROOT)), "files": len(expected),
                                "bytes": archive.stat().st_size,
                                "sha256": hashlib.sha256(archive.read_bytes()).hexdigest()})
        print(json.dumps(results, indent=2))
    finally:
        for candidate, *_ in staged:
            candidate.unlink(missing_ok=True)


if __name__ == "__main__":
    main()
