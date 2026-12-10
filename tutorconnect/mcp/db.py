"""Read-only MySQL helper for the TutorConnect MCP server."""

from __future__ import annotations

import os
from datetime import date, datetime
from decimal import Decimal
from pathlib import Path
from typing import Any

import pymysql
from pymysql.cursors import DictCursor


def _load_local_env() -> None:
    """Load mcp/.env if present without overriding already-set env vars."""
    env_path = Path(__file__).resolve().parent / ".env"
    if not env_path.is_file():
        return
    for raw_line in env_path.read_text(encoding="utf-8").splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, val = line.split("=", 1)
        key = key.strip()
        val = val.strip().strip('"').strip("'")
        if key and key not in os.environ:
            os.environ[key] = val


def get_db_config() -> dict[str, Any]:
    _load_local_env()
    return {
        "host": os.environ.get("MCP_DB_HOST", "127.0.0.1"),
        "port": int(os.environ.get("MCP_DB_PORT", "3306")),
        "user": os.environ.get("MCP_DB_USER", "tutorconnect_mcp"),
        "password": os.environ.get("MCP_DB_PASS", "McpReadOnly!2026"),
        "database": os.environ.get("MCP_DB_NAME", "tutorconnect"),
    }


def get_connection() -> pymysql.connections.Connection:
    cfg = get_db_config()
    return pymysql.connect(
        host=cfg["host"],
        port=cfg["port"],
        user=cfg["user"],
        password=cfg["password"],
        database=cfg["database"],
        charset="utf8mb4",
        cursorclass=DictCursor,
        autocommit=True,
        connect_timeout=5,
        read_timeout=10,
    )


def json_safe(value: Any) -> Any:
    """Convert Decimal and datetime/date objects into JSON-serializable primitives."""
    if isinstance(value, Decimal):
        return float(value)
    if isinstance(value, (datetime, date)):
        return value.isoformat()
    if isinstance(value, dict):
        return {k: json_safe(v) for k, v in value.items()}
    if isinstance(value, list):
        return [json_safe(item) for item in value]
    return value


def query_all(sql: str, params: tuple[Any, ...] = ()) -> list[dict[str, Any]]:
    conn = get_connection()
    try:
        with conn.cursor() as cur:
            cur.execute(sql, params)
            rows = cur.fetchall()
            return [json_safe(dict(row)) for row in rows]
    finally:
        conn.close()


def query_one(sql: str, params: tuple[Any, ...] = ()) -> dict[str, Any] | None:
    conn = get_connection()
    try:
        with conn.cursor() as cur:
            cur.execute(sql, params)
            row = cur.fetchone()
            return json_safe(dict(row)) if row else None
    finally:
        conn.close()
