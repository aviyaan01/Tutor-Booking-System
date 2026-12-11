"""CLI tests for the TutorConnect Read-Only MCP server & least-privilege DB user."""

from __future__ import annotations

import json
import subprocess
import sys
from pathlib import Path

import pymysql

MCP_DIR = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(MCP_DIR))

from db import get_connection  # noqa: E402
from server import (  # noqa: E402
    get_course,
    get_tutor,
    platform_stats,
    search_courses,
    search_tutors,
)

passed = 0
failed = 0


def check(label: str, condition: bool, detail: str = "") -> None:
    global passed, failed
    if condition:
        passed += 1
        print(f"PASS: {label}")
    else:
        failed += 1
        suffix = f" ({detail})" if detail else ""
        print(f"FAIL: {label}{suffix}")


def main() -> int:
    # 1. platform_stats()
    stats = json.loads(platform_stats())
    check(
        "platform_stats returns integer counts",
        isinstance(stats.get("verified_tutors"), int)
        and isinstance(stats.get("published_courses"), int)
        and isinstance(stats.get("completed_sessions"), int),
    )

    # 2. search_tutors() clamps limit to 20 and exposes no PII
    res_tutors = json.loads(search_tutors(subject="", max_monthly_price=50000, min_rating=0, limit=999))
    serialized_tutors = json.dumps(res_tutors)
    check(
        "search_tutors clamps limit to 20 and returns public fields only",
        res_tutors.get("limit") == 20
        and res_tutors.get("count", 0) <= 20
        and "email" not in serialized_tutors
        and "password_hash" not in serialized_tutors
        and "phone" not in serialized_tutors,
    )

    # 3. get_tutor() valid & invalid
    if res_tutors.get("tutors"):
        tid = int(res_tutors["tutors"][0]["user_id"])
        t_detail = json.loads(get_tutor(tid))
        check(
            "get_tutor returns public tutor, subjects, and plans",
            "tutor" in t_detail and isinstance(t_detail.get("subjects"), list) and isinstance(t_detail.get("plans"), list),
        )
    bad_tutor = json.loads(get_tutor(0))
    check("get_tutor rejects non-positive ID", "error" in bad_tutor)

    # 4. search_courses() & invalid price_type
    res_courses = json.loads(search_courses(query="", price_type="", limit=50))
    check(
        "search_courses clamps limit to 20",
        res_courses.get("limit") == 20 and res_courses.get("count", 0) <= 20,
    )
    bad_price_type = json.loads(search_courses(query="", price_type="crypto"))
    check("search_courses rejects invalid price_type", "error" in bad_price_type)

    # 5. get_course() returns lesson titles and NEVER video_path
    if res_courses.get("courses"):
        cid = int(res_courses["courses"][0]["id"])
        c_detail = json.loads(get_course(cid))
        c_serialized = json.dumps(c_detail)
        check(
            "get_course returns course + lessons without video_path",
            "course" in c_detail and isinstance(c_detail.get("lessons"), list) and "video_path" not in c_serialized,
        )

    # 6. Least-privilege DB check: MCP MySQL user MUST FAIL to read private tables
    private_queries = [
        ("users.email", "SELECT email FROM users LIMIT 1"),
        ("users.password_hash", "SELECT password_hash FROM users LIMIT 1"),
        ("payments", "SELECT id FROM payments LIMIT 1"),
        ("messages", "SELECT body FROM messages LIMIT 1"),
        ("notifications", "SELECT message FROM notifications LIMIT 1"),
        ("verification_documents", "SELECT id FROM verification_documents LIMIT 1"),
    ]
    conn = get_connection()
    try:
        for name, sql in private_queries:
            denied = False
            try:
                with conn.cursor() as cur:
                    cur.execute(sql)
            except pymysql.err.OperationalError:
                denied = True
            except pymysql.err.ProgrammingError:
                denied = True
            check(f"MCP MySQL user denied SELECT on {name}", denied)
    finally:
        conn.close()

    # 7. Stdio JSON-RPC smoke test with real server.py process
    proc = subprocess.Popen(
        [sys.executable, str(MCP_DIR / "server.py")],
        stdin=subprocess.PIPE,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        text=True,
    )
    try:
        init_req = json.dumps({
            "jsonrpc": "2.0",
            "id": 1,
            "method": "initialize",
            "params": {
                "protocolVersion": "2024-11-05",
                "capabilities": {},
                "clientInfo": {"name": "test-client", "version": "1.0.0"},
            },
        }) + "\n"
        proc.stdin.write(init_req)
        proc.stdin.flush()
        first_line = proc.stdout.readline().strip()
        init_resp = json.loads(first_line) if first_line else {}
        check(
            "stdio JSON-RPC initialize responds cleanly on stdout",
            init_resp.get("id") == 1 and "result" in init_resp,
            detail=first_line[:120],
        )
    finally:
        proc.terminate()
        proc.wait(timeout=5)

    print(f"\nSummary: {passed} passed, {failed} failed.")
    return 1 if failed > 0 else 0


if __name__ == "__main__":
    raise SystemExit(main())
