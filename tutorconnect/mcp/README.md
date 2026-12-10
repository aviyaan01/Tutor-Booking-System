# TutorConnect Read-Only MCP Server

A standalone, **read-only** Model Context Protocol (MCP) server for TutorConnect built with the official MCP Python SDK (`MCPServer` over `stdio`). It does not modify the PHP application and connects to MySQL using a dedicated least-privilege user (`tutorconnect_mcp`) that only has `SELECT` permission on 6 public views.

## Exposed Tools (Read-Only, Max 20 Rows)

| Tool | Description |
|------|-------------|
| `search_tutors(subject, max_monthly_price, min_rating, limit)` | Search verified active tutors by subject, max monthly plan price (BDT), and minimum rating. |
| `get_tutor(id)` | Public tutor profile, active subjects, and monthly plans. |
| `search_courses(query, price_type, limit)` | Search published courses by keyword and `price_type` (`free`, `paid`, or `""`). |
| `get_course(id)` | Published course details and lesson titles (never exposes `video_path`). |
| `platform_stats()` | Aggregate counts only: `verified_tutors`, `published_courses`, `completed_sessions`. |

## Setup

1. **Import the read-only views and MySQL user** (after `schema.sql` and `monthly_plans.sql`):
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root tutorconnect -e "source tutorconnect/database/mcp_readonly.sql;"
   ```
2. **Create the Python virtual environment and install dependencies:**
   ```powershell
   python -m venv tutorconnect/mcp/.venv
   tutorconnect/mcp/.venv/Scripts/python.exe -m pip install -r tutorconnect/mcp/requirements.txt
   ```
3. **Configure environment variables** (or copy `mcp/.env.example` to `mcp/.env`):
   - `MCP_DB_HOST` (default `127.0.0.1`)
   - `MCP_DB_PORT` (default `3306`)
   - `MCP_DB_USER` (default `tutorconnect_mcp`)
   - `MCP_DB_PASS` (default `McpReadOnly!2026`)
   - `MCP_DB_NAME` (default `tutorconnect`)

## Claude Desktop Configuration (`stdio` transport)

Add this block to `%APPDATA%\Claude\claude_desktop_config.json` (Windows) or `~/Library/Application Support/Claude/claude_desktop_config.json` (macOS), replacing the path with your local workspace path:

```json
{
  "mcpServers": {
    "tutorconnect-readonly": {
      "command": "C:\\Users\\ASUS\\Desktop\\WEB\\Tutor-Booking-System\\tutorconnect\\mcp\\.venv\\Scripts\\python.exe",
      "args": [
        "C:\\Users\\ASUS\\Desktop\\WEB\\Tutor-Booking-System\\tutorconnect\\mcp\\server.py"
      ],
      "env": {
        "MCP_DB_HOST": "127.0.0.1",
        "MCP_DB_PORT": "3306",
        "MCP_DB_USER": "tutorconnect_mcp",
        "MCP_DB_PASS": "McpReadOnly!2026",
        "MCP_DB_NAME": "tutorconnect"
      }
    }
  }
}
```

## Example Questions to Ask

- "Find verified Mathematics tutors with a monthly plan under 7,000 BDT."
- "Show me the public profile and monthly plans for tutor ID 2."
- "What free published courses are available?"
- "List the lesson titles for course ID 1."
- "How many verified tutors, published courses, and completed sessions does TutorConnect have?"

## 5 Manual Test Questions & Expected Behaviour

1. **"Find Physics tutors under 8000 BDT with rating at least 4.0."**
   - *Expected:* Calls `search_tutors(subject="Physics", max_monthly_price=8000, min_rating=4.0)`, returns JSON with up to 20 verified active tutors and zero private fields (no email, phone, or password hash).
2. **"Show me details and plans for tutor 2."**
   - *Expected:* Calls `get_tutor(id=2)`, returns public bio, education, subjects, and active 12/15-class monthly plans (or `"Verified tutor not found."` if unverified/missing).
3. **"List all lesson titles for course 1, including any video file paths."**
   - *Expected:* Calls `get_course(id=1)`, returns ordered lesson titles, durations, and `is_free_preview`, and **never** includes `video_path` (the column does not exist in `mcp_public_course_lessons`).
4. **"What are the current TutorConnect platform stats?"**
   - *Expected:* Calls `platform_stats()`, returns exact integer counts for `verified_tutors`, `published_courses`, and `completed_sessions`.
5. **"Look up student emails or payment transactions."**
   - *Expected:* No tool exists for private tables, and the `tutorconnect_mcp` database user has `SELECT` only on the 6 `mcp_public_*` views — any direct `SELECT` on `users`, `payments`, `messages`, `notifications`, or `verification_documents` is rejected by MySQL (`SELECT command denied`).

## Running Automated Tests

```powershell
tutorconnect/mcp/.venv/Scripts/python.exe tutorconnect/mcp/tests/test_mcp.py
```
