"""TutorConnect Read-Only MCP Server (stdio transport)."""

from __future__ import annotations

import json
import logging
import sys
from typing import Any

from mcp.server.mcpserver import MCPServer

from db import query_all, query_one

# Never write logs to stdout in a stdio MCP server; stdout is reserved for JSON-RPC.
logging.basicConfig(stream=sys.stderr, level=logging.INFO)
logger = logging.getLogger("tutorconnect_mcp")

MAX_ROWS = 20

mcp = MCPServer("TutorConnect Read-Only")


def _escape_like(value: str) -> str:
    return value.replace("!", "!!").replace("%", "!%").replace("_", "!_")


def _json_response(payload: dict[str, Any]) -> str:
    return json.dumps(payload, ensure_ascii=False)


def _clamp_limit(limit: int) -> int:
    return max(1, min(MAX_ROWS, int(limit)))


@mcp.tool()
def search_tutors(
    subject: str = "",
    max_monthly_price: float | None = None,
    min_rating: float | None = None,
    limit: int = 10,
) -> str:
    """Search verified, active tutors by subject, max monthly plan price (BDT), and minimum rating. Max 20 rows."""
    safe_limit = _clamp_limit(limit)
    clean_subject = subject.strip()[:80]

    where = ["1 = 1"]
    params: list[Any] = []

    if clean_subject:
        like = f"%{_escape_like(clean_subject)}%"
        where.append(
            "EXISTS (SELECT 1 FROM mcp_public_tutor_subjects ts "
            "WHERE ts.tutor_id = t.user_id AND ts.subject_name LIKE %s ESCAPE '!')"
        )
        params.append(like)

    if max_monthly_price is not None:
        clamped_price = max(0.0, min(100000.0, float(max_monthly_price)))
        where.append("t.min_monthly_price IS NOT NULL AND t.min_monthly_price <= %s")
        params.append(clamped_price)

    if min_rating is not None:
        clamped_rating = max(0.0, min(5.0, float(min_rating)))
        where.append("t.avg_rating >= %s")
        params.append(clamped_rating)

    sql = f"""
        SELECT
            t.user_id,
            t.name,
            t.tutor_type,
            t.mode,
            t.education,
            t.experience_years,
            t.avg_rating,
            t.review_count,
            t.min_monthly_price,
            t.subjects_list
        FROM mcp_public_tutors t
        WHERE {' AND '.join(where)}
        ORDER BY t.avg_rating DESC, t.review_count DESC, t.user_id ASC
        LIMIT %s
    """
    params.append(safe_limit)

    rows = query_all(sql, tuple(params))
    return _json_response({"count": len(rows), "limit": safe_limit, "tutors": rows})


@mcp.tool()
def get_tutor(id: int) -> str:
    """Get public profile details, subjects, and active monthly plans for one verified tutor."""
    tutor_id = int(id)
    if tutor_id <= 0:
        return _json_response({"error": "Tutor ID must be a positive integer."})

    tutor = query_one(
        """
        SELECT user_id, name, tutor_type, bio, mode, education, experience_years,
               avg_rating, review_count, min_monthly_price, subjects_list
        FROM mcp_public_tutors
        WHERE user_id = %s
        LIMIT 1
        """,
        (tutor_id,),
    )
    if not tutor:
        return _json_response({"error": "Verified tutor not found."})

    subjects = query_all(
        "SELECT subject_id, subject_name FROM mcp_public_tutor_subjects WHERE tutor_id = %s ORDER BY subject_name ASC LIMIT 20",
        (tutor_id,),
    )
    plans = query_all(
        "SELECT classes_per_month, session_minutes, price FROM mcp_public_tutor_plans WHERE tutor_id = %s ORDER BY classes_per_month ASC LIMIT 10",
        (tutor_id,),
    )

    return _json_response({"tutor": tutor, "subjects": subjects, "plans": plans})


@mcp.tool()
def search_courses(
    query: str = "",
    price_type: str = "",
    limit: int = 10,
) -> str:
    """Search published courses by title/description keyword and price_type ('free', 'paid', or ''). Max 20 rows."""
    safe_limit = _clamp_limit(limit)
    clean_query = query.strip()[:100]
    clean_price_type = price_type.strip().lower()

    if clean_price_type not in ("", "free", "paid"):
        return _json_response({"error": "price_type must be 'free', 'paid', or empty."})

    where = ["1 = 1"]
    params: list[Any] = []

    if clean_query:
        like = f"%{_escape_like(clean_query)}%"
        where.append("(c.title LIKE %s ESCAPE '!' OR COALESCE(c.description, '') LIKE %s ESCAPE '!')")
        params.extend([like, like])

    if clean_price_type == "free":
        where.append("c.price = 0")
    elif clean_price_type == "paid":
        where.append("c.price > 0")

    sql = f"""
        SELECT
            c.id,
            c.tutor_id,
            c.tutor_name,
            c.subject_id,
            c.subject_name,
            c.title,
            c.price,
            c.rating_avg,
            c.rating_count
        FROM mcp_public_courses c
        WHERE {' AND '.join(where)}
        ORDER BY c.rating_avg DESC, c.rating_count DESC, c.id DESC
        LIMIT %s
    """
    params.append(safe_limit)

    rows = query_all(sql, tuple(params))
    return _json_response({"count": len(rows), "limit": safe_limit, "courses": rows})


@mcp.tool()
def get_course(id: int) -> str:
    """Get public course details and ordered lesson titles (never video paths) for a published course."""
    course_id = int(id)
    if course_id <= 0:
        return _json_response({"error": "Course ID must be a positive integer."})

    course = query_one(
        """
        SELECT id, tutor_id, tutor_name, subject_id, subject_name, title,
               description, price, rating_avg, rating_count, created_at
        FROM mcp_public_courses
        WHERE id = %s
        LIMIT 1
        """,
        (course_id,),
    )
    if not course:
        return _json_response({"error": "Published course not found."})

    lessons = query_all(
        """
        SELECT id, title, duration_seconds, position, is_free_preview
        FROM mcp_public_course_lessons
        WHERE course_id = %s
        ORDER BY position ASC, id ASC
        LIMIT 50
        """,
        (course_id,),
    )

    return _json_response({"course": course, "lessons": lessons})


@mcp.tool()
def platform_stats() -> str:
    """Return aggregate public platform counts (verified tutors, published courses, completed sessions)."""
    row = query_one(
        "SELECT verified_tutors, published_courses, completed_sessions FROM mcp_public_platform_stats LIMIT 1"
    )
    if not row:
        return _json_response({"verified_tutors": 0, "published_courses": 0, "completed_sessions": 0})
    return _json_response(row)


if __name__ == "__main__":
    mcp.run(transport="stdio")
