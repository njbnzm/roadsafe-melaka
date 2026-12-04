"""
queries.py - THE ONLY SQL THE HUB API IS ALLOWED TO RUN (RoadSafe Melaka, Group 14)
===================================================================================
The website on Exabytes calls these by name:  GET /api/<source>/query/<name>,  POST /api/<source>/action/<name>.
Sources (see SOURCES in .env):
  reports      Accident Report       SQL Server (Izzati)       tables in CAPITALS
  inspections  Road Inspection       PostgreSQL (Fiqrah)       tables in lowercase
  enforcement  Traffic Enforcement   PostgreSQL, Ubuntu (Najib) tables in lowercase
The two MySQL databases (Users, Cases) are on the Exabytes server, so the website reads them directly.

Rules used throughout
1. Every value is a ? and is listed in "params", in the same order as the ? marks.
2. The Hub refuses empty values, so the website sends '__null__' for "no value" and the SQL turns it
   back into NULL with NULLIF(?, '__null__'). PostgreSQL then needs a cast for non-text columns.
3. Filters that can be switched off take the value 'all':  (? = 'all' OR status = ?).
4. Lists are paged with ROW_NUMBER() and two values, offset and end (offset + page size).
   This works the same on SQL Server, PostgreSQL and MySQL.
5. "In this list" filters take one comma-separated value, e.g. 'LOC0001,LOC0004'.
   SQL Server / MySQL:  CONCAT(',', ?, ',') LIKE CONCAT('%,', col, ',%')
   PostgreSQL:          col = ANY(string_to_array(?, ','))
6. The report queries avoid SQL Server-only syntax (no TOP, no GETDATE), so the same text also runs on the
   MySQL copy used for local testing (docs/LOCAL-TESTING.md).
"""

N = "'__null__'"   # the "no value" marker, as an SQL literal


def q(sql, *params):
    return {"sql": " ".join(sql.split()), "params": list(params)}


def dumps(tables):
    """SELECT * per table, for the website's Database maintenance backups."""
    return {f"dump_{t}": q(f"SELECT * FROM {t}") for t in tables}


IN_LIST = "CONCAT(',', ?, ',') LIKE CONCAT('%,', {col}, ',%')"


# ============================================================ Accident Report (SQL Server)
REPORT_LIST_WHERE = """
    FROM ACCIDENT_REPORT r LEFT JOIN ACCIDENT_LOCATION l ON l.report_id = r.report_id
    WHERE (? = 'all' OR r.status = ?)
      AND (r.report_id LIKE ? OR l.location_description LIKE ? OR r.reporter_name LIKE ?)"""

REPORTS = {
    # --- public dashboard and "My reports"
    "report_counts": q("""
        SELECT SUM(CASE WHEN date_submitted >= ? THEN 1 ELSE 0 END) AS received,
               SUM(CASE WHEN date_submitted >= ? AND status = 'Verified' THEN 1 ELSE 0 END) AS verified,
               SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending
        FROM ACCIDENT_REPORT""", "since", "since"),
    "verified_by_location": q("""
        SELECT l.location_description, COUNT(*) AS total
        FROM ACCIDENT_REPORT r JOIN ACCIDENT_LOCATION l ON l.report_id = r.report_id
        WHERE r.status = 'Verified' AND r.date_submitted >= ?
        GROUP BY l.location_description""", "since"),
    "my_status_counts": q("SELECT status, COUNT(*) AS total FROM ACCIDENT_REPORT WHERE user_id = ? GROUP BY status", "user_id"),
    "my_report": q("""
        SELECT r.*, l.location_description, v.verification_date, v.case_id
        FROM ACCIDENT_REPORT r
        LEFT JOIN ACCIDENT_LOCATION l ON l.report_id = r.report_id
        LEFT JOIN ACCIDENT_VERIFY v ON v.verify_id = r.verify_id
        WHERE r.report_id = ? AND r.user_id = ?""", "report_id", "user_id"),
    "my_reports": q("""
        SELECT r.report_id, r.report_type, r.date_submitted, r.status, l.location_description, v.case_id, v.verification_date
        FROM ACCIDENT_REPORT r
        LEFT JOIN ACCIDENT_LOCATION l ON l.report_id = r.report_id
        LEFT JOIN ACCIDENT_VERIFY v ON v.verify_id = r.verify_id
        WHERE r.user_id = ?
        ORDER BY r.date_submitted DESC""", "user_id"),

    # --- police report queue
    "report_list": q(f"""
        SELECT * FROM (
            SELECT r.report_id, r.report_type, r.date_submitted, r.status, r.reporter_name, l.location_description,
                   ROW_NUMBER() OVER (ORDER BY CASE WHEN ? = 'asc' THEN r.date_submitted END ASC, r.date_submitted DESC) AS rn
            {REPORT_LIST_WHERE}
        ) x WHERE rn > ? AND rn <= ? ORDER BY rn""",
        "order", "status", "status", "search", "search", "search", "offset", "end"),
    "report_count": q(f"SELECT COUNT(*) AS total {REPORT_LIST_WHERE}", "status", "status", "search", "search", "search"),
    "report_detail": q("""
        SELECT r.*, l.location_id, l.location_description, l.location_verified, v.verification_date, v.case_id
        FROM ACCIDENT_REPORT r
        LEFT JOIN ACCIDENT_LOCATION l ON l.report_id = r.report_id
        LEFT JOIN ACCIDENT_VERIFY v ON v.verify_id = r.verify_id
        WHERE r.report_id = ?""", "report_id"),
    "report_status": q("""
        SELECT r.report_id, r.status, l.location_id
        FROM ACCIDENT_REPORT r LEFT JOIN ACCIDENT_LOCATION l ON l.report_id = r.report_id
        WHERE r.report_id = ?""", "report_id"),

    # --- police dashboard and maps
    "verified_by_type": q("""
        SELECT report_type, COUNT(*) AS total FROM ACCIDENT_REPORT
        WHERE status = 'Verified' AND date_submitted >= ?
        GROUP BY report_type ORDER BY COUNT(*) DESC""", "since"),
    "accidents_map": q("""
        SELECT r.report_id, r.report_type, r.date_submitted, r.latitude, r.longitude, l.location_description
        FROM ACCIDENT_REPORT r JOIN ACCIDENT_LOCATION l ON l.report_id = r.report_id
        WHERE r.status = 'Verified' AND r.date_submitted >= ?
        ORDER BY r.date_submitted DESC""", "since"),
    "busiest_locations": q("""
        SELECT * FROM (
            SELECT l.location_description AS label, AVG(r.latitude) AS lat, AVG(r.longitude) AS lng, COUNT(*) AS accidents,
                   ROW_NUMBER() OVER (ORDER BY COUNT(*) DESC) AS rn
            FROM ACCIDENT_REPORT r JOIN ACCIDENT_LOCATION l ON l.report_id = r.report_id
            WHERE r.status = 'Verified' AND r.date_submitted >= ?
            GROUP BY l.location_description
        ) x WHERE rn <= 5 ORDER BY rn""", "since"),

    # --- looked up from other modules by location ID (cases point at ACCIDENT_LOCATION)
    "locations_by_ids": q(f"SELECT location_id, location_description FROM ACCIDENT_LOCATION WHERE {IN_LIST.format(col='location_id')}", "ids"),
    "points_by_location_ids": q(f"""
        SELECT l.location_id, r.latitude, r.longitude
        FROM ACCIDENT_LOCATION l JOIN ACCIDENT_REPORT r ON r.report_id = l.report_id
        WHERE {IN_LIST.format(col='l.location_id')}""", "ids"),
    "origin_by_location": q("""
        SELECT l.location_description, rp.report_id, rp.report_type, rp.date_submitted, rp.reporter_name,
               rp.reporter_contact, rp.statement, rp.latitude, rp.longitude
        FROM ACCIDENT_LOCATION l JOIN ACCIDENT_REPORT rp ON rp.report_id = l.report_id
        WHERE l.location_id = ?""", "location_id"),

    # --- next IDs
    "max_report_id": q("SELECT MAX(report_id) AS last_id FROM ACCIDENT_REPORT"),
    "max_location_id": q("SELECT MAX(location_id) AS last_id FROM ACCIDENT_LOCATION"),
    "max_verify_id": q("SELECT MAX(verify_id) AS last_id FROM ACCIDENT_VERIFY"),

    # --- federated (same name and columns on every laptop database)
    "status_summary": q("SELECT 'Accident reports' AS item, status, COUNT(*) AS total FROM ACCIDENT_REPORT GROUP BY status"),

    **dumps(["ACCIDENT_VERIFY", "ACCIDENT_REPORT", "ACCIDENT_LOCATION"]),
}

REPORT_ACTIONS = {
    "insert_report": q("""
        INSERT INTO ACCIDENT_REPORT (report_id, reporter_name, report_type, date_submitted, reporter_contact, statement,
                                     status, latitude, longitude, user_id, verify_id)
        VALUES (?, ?, ?, ?, ?, ?, 'Pending', ?, ?, ?, NULL)""",
        "report_id", "reporter_name", "report_type", "date_submitted", "reporter_contact", "statement",
        "latitude", "longitude", "user_id"),
    "insert_location": q("""
        INSERT INTO ACCIDENT_LOCATION (location_id, location_description, location_verified, report_id)
        VALUES (?, ?, 0, ?)""", "location_id", "location_description", "report_id"),
    "delete_location_of_report": q("DELETE FROM ACCIDENT_LOCATION WHERE report_id = ?", "report_id"),
    "delete_report": q("DELETE FROM ACCIDENT_REPORT WHERE report_id = ? AND verify_id IS NULL", "report_id"),
    "insert_verify": q(f"""
        INSERT INTO ACCIDENT_VERIFY (verify_id, verification_status, verification_date, case_id)
        VALUES (?, ?, ?, NULLIF(?, {N}))""", "verify_id", "verification_status", "verification_date", "case_id"),
    # Only a report still Pending can be claimed, so two officers cannot both decide it.
    "claim_report": q("UPDATE ACCIDENT_REPORT SET status = ?, verify_id = ? WHERE report_id = ? AND status = 'Pending'",
                      "status", "verify_id", "report_id"),
    "verify_location": q("UPDATE ACCIDENT_LOCATION SET location_verified = 1 WHERE report_id = ?", "report_id"),
    "delete_verify": q("DELETE FROM ACCIDENT_VERIFY WHERE verify_id = ?", "verify_id"),
}


# ============================================================ Road Inspection (PostgreSQL)
INSPECTION_LIST_WHERE = """
    FROM inspection_schedule s LEFT JOIN hazard_record h ON h.schedule_id = s.schedule_id
    WHERE (? = 'all' OR s.status = ?)
      AND (s.inspector_id = ? OR (s.status = 'Requested' AND s.inspector_id IS NULL))"""

ACTION_LIST_WHERE = """
    FROM corrective_action a
    JOIN hazard_record h ON h.hazard_id = a.hazard_id
    JOIN inspection_schedule s ON s.schedule_id = h.schedule_id
    WHERE (? = 'all' OR (? = 'open' AND a.action_status <> 'Completed') OR a.action_status = ?)
      AND (? = 'all' OR a.assigned_agency = ?)"""

SEVERITY_ORDER = "CASE h.severity_level WHEN 'Critical' THEN 1 WHEN 'High' THEN 2 WHEN 'Medium' THEN 3 ELSE 4 END"

INSPECTIONS = {
    # --- dashboard and maps
    "open_hazards_by_type": q("""
        SELECT h.hazard_type, h.severity_level, COUNT(*) AS total FROM hazard_record h
        WHERE EXISTS (SELECT 1 FROM corrective_action a WHERE a.hazard_id = h.hazard_id AND a.action_status <> 'Completed')
        GROUP BY h.hazard_type, h.severity_level"""),
    "my_upcoming_count": q("""
        SELECT COUNT(*) AS total FROM inspection_schedule
        WHERE inspector_id = ? AND status IN ('Scheduled', 'In Progress')""", "inspector_id"),
    "open_hazards_map": q("""
        SELECT DISTINCT h.hazard_id, h.hazard_type, h.severity_level, h.latitude, h.longitude
        FROM hazard_record h JOIN corrective_action a ON a.hazard_id = h.hazard_id
        WHERE a.action_status <> 'Completed'"""),
    "scheduled_map": q("""
        SELECT schedule_id, inspection_date, location_area, status, case_id FROM inspection_schedule
        WHERE status IN ('Scheduled', 'In Progress') ORDER BY inspection_date"""),

    # --- inspection list
    "inspection_list": q(f"""
        SELECT * FROM (
            SELECT s.*, COUNT(h.hazard_id) AS hazards,
                   ROW_NUMBER() OVER (ORDER BY CASE WHEN ? = 'asc' THEN s.inspection_date END ASC, s.inspection_date DESC) AS rn
            {INSPECTION_LIST_WHERE}
            GROUP BY s.schedule_id
        ) x WHERE rn > ? AND rn <= ? ORDER BY rn""", "order", "status", "status", "inspector_id", "offset", "end"),
    "inspection_count": q(f"SELECT COUNT(DISTINCT s.schedule_id) AS total {INSPECTION_LIST_WHERE}", "status", "status", "inspector_id"),
    "requested_count": q("SELECT COUNT(*) AS total FROM inspection_schedule WHERE status = 'Requested'"),
    "covered_case_ids": q("SELECT DISTINCT case_id FROM inspection_schedule WHERE case_id IS NOT NULL AND status <> 'Cancelled'"),
    "inspections_for_case": q("""
        SELECT s.*, COUNT(h.hazard_id) AS hazards
        FROM inspection_schedule s LEFT JOIN hazard_record h ON h.schedule_id = s.schedule_id
        WHERE s.case_id = ? GROUP BY s.schedule_id ORDER BY s.inspection_date""", "case_id"),
    "open_for_case": q("""
        SELECT schedule_id FROM inspection_schedule
        WHERE case_id = ? AND status IN ('Requested', 'Scheduled', 'In Progress') LIMIT 1""", "case_id"),

    # --- one inspection
    "inspection_by_id": q("SELECT * FROM inspection_schedule WHERE schedule_id = ?", "schedule_id"),
    "hazards_for_schedule": q("SELECT * FROM hazard_record WHERE schedule_id = ? ORDER BY reported_at", "schedule_id"),
    "actions_for_schedule": q("""
        SELECT a.* FROM corrective_action a JOIN hazard_record h ON h.hazard_id = a.hazard_id
        WHERE h.schedule_id = ? ORDER BY a.action_id""", "schedule_id"),
    "hazards_summary": q(f"""
        SELECT h.hazard_type, h.severity_level, h.description FROM hazard_record h
        WHERE h.schedule_id = ? ORDER BY {SEVERITY_ORDER}""", "schedule_id"),
    "hazard_by_id": q("SELECT * FROM hazard_record WHERE hazard_id = ?", "hazard_id"),

    # --- maintenance list
    "action_list": q(f"""
        SELECT * FROM (
            SELECT a.*, h.hazard_type, h.severity_level, h.reported_at, h.description AS hazard_description,
                   s.schedule_id, s.location_area,
                   ROW_NUMBER() OVER (ORDER BY CASE WHEN a.action_status = 'Completed' THEN 1 ELSE 0 END,
                                               {SEVERITY_ORDER}, h.reported_at) AS rn
            {ACTION_LIST_WHERE}
        ) x WHERE rn > ? AND rn <= ? ORDER BY rn""", "status", "status", "status", "agency", "agency", "offset", "end"),
    "action_count": q(f"SELECT COUNT(*) AS total {ACTION_LIST_WHERE}", "status", "status", "status", "agency", "agency"),
    "action_by_id": q("SELECT * FROM corrective_action WHERE action_id = ?", "action_id"),

    # --- next IDs
    "max_schedule_id": q("SELECT MAX(schedule_id) AS last_id FROM inspection_schedule"),
    "max_hazard_id": q("SELECT MAX(hazard_id) AS last_id FROM hazard_record"),
    "max_action_id": q("SELECT MAX(action_id) AS last_id FROM corrective_action"),

    "status_summary": q("SELECT 'Road inspections' AS item, status, COUNT(*) AS total FROM inspection_schedule GROUP BY status"),

    **dumps(["inspection_schedule", "hazard_record", "corrective_action"]),
}

INSPECTION_ACTIONS = {
    "insert_request": q("""
        INSERT INTO inspection_schedule (schedule_id, inspection_date, location_area, status, case_id, inspector_id)
        VALUES (?, ?, ?, 'Requested', ?, NULL)""", "schedule_id", "inspection_date", "location_area", "case_id"),
    "insert_schedule": q(f"""
        INSERT INTO inspection_schedule (schedule_id, inspection_date, location_area, status, case_id, inspector_id)
        VALUES (?, ?, ?, 'Scheduled', NULLIF(?, {N}), ?)""",
        "schedule_id", "inspection_date", "location_area", "case_id", "inspector_id"),
    # Only an untaken request can be accepted, so two inspectors cannot both take it.
    "accept_request": q("""
        UPDATE inspection_schedule SET status = 'Scheduled', inspector_id = ?, inspection_date = ?
        WHERE schedule_id = ? AND status = 'Requested'""", "inspector_id", "inspection_date", "schedule_id"),
    "set_inspection_status": q("UPDATE inspection_schedule SET status = ? WHERE schedule_id = ?", "status", "schedule_id"),
    "insert_hazard": q(f"""
        INSERT INTO hazard_record (hazard_id, hazard_type, severity_level, latitude, longitude, description,
                                   image_url, reported_at, schedule_id)
        VALUES (?, ?, ?, ?, ?, ?, NULLIF(?, {N}), ?, ?)""",
        "hazard_id", "hazard_type", "severity_level", "latitude", "longitude", "description",
        "image_url", "reported_at", "schedule_id"),
    "insert_action": q("""
        INSERT INTO corrective_action (action_id, action_details, assigned_agency, action_status, completed_at,
                                       hazard_id, user_id, assigned_to)
        VALUES (?, ?, ?, 'Pending', NULL, ?, ?, ?)""",
        "action_id", "action_details", "assigned_agency", "hazard_id", "user_id", "assigned_to"),
    "set_action_status": q(f"""
        UPDATE corrective_action SET action_status = ?, completed_at = NULLIF(?, {N})::timestamp
        WHERE action_id = ?""", "action_status", "completed_at", "action_id"),
}


# ============================================================ Traffic Enforcement (PostgreSQL, Ubuntu)
ACTIVITY_LIST_WHERE = """
    FROM enforcement_activity a LEFT JOIN traffic_violation v ON v.activity_id = a.activity_id
    WHERE (? = 'all' OR a.status = ?) AND (? = 'all' OR a.activity_type = ?)"""

VIOLATION_LIST_WHERE = """
    FROM traffic_violation v
    JOIN violation_type t ON t.violation_type_id = v.violation_type_id
    LEFT JOIN enforcement_outcome o ON o.violation_id = v.violation_id
    LEFT JOIN enforcement_activity a ON a.activity_id = v.activity_id
    WHERE (? = 'all' OR v.violation_type_id = ?)
      AND (? = 'all' OR (? = 'none' AND o.outcome_id IS NULL) OR o.outcome_type = ?)
      AND (? = 'all' OR (? = 'patrol' AND v.activity_id IS NOT NULL) OR (? = 'case' AND v.case_id IS NOT NULL))
      AND (v.violation_id ILIKE ? OR COALESCE(v.case_id, '') ILIKE ? OR COALESCE(a.activity_name, '') ILIKE ?
           OR v.identity_id = ANY(string_to_array(?, ',')))"""

VIOLATION_FILTERS = ["type", "type", "outcome", "outcome", "outcome", "source", "source", "source",
                     "search", "search", "search", "people"]

ENFORCEMENT = {
    # --- dashboard and maps
    "upcoming_activities": q("""
        SELECT * FROM enforcement_activity
        WHERE status IN ('Planned', 'Ongoing') AND start_time <= ? ORDER BY start_time""", "until"),
    "active_activities_map": q("""
        SELECT activity_id, activity_name, start_time, status, latitude, longitude FROM enforcement_activity
        WHERE status IN ('Planned', 'Ongoing') ORDER BY start_time"""),
    "violation_types": q("SELECT violation_type_id, violation_name FROM violation_type ORDER BY violation_type_id"),
    "others_type_id": q("SELECT violation_type_id FROM violation_type WHERE violation_name = 'Others'"),

    # --- patrol list and one patrol
    "activity_list": q(f"""
        SELECT * FROM (
            SELECT a.*, COUNT(v.violation_id) AS violations,
                   ROW_NUMBER() OVER (ORDER BY CASE WHEN ? = 'asc' THEN a.start_time END ASC, a.start_time DESC) AS rn
            {ACTIVITY_LIST_WHERE}
            GROUP BY a.activity_id
        ) x WHERE rn > ? AND rn <= ? ORDER BY rn""", "order", "status", "status", "type", "type", "offset", "end"),
    "activity_count": q(f"SELECT COUNT(DISTINCT a.activity_id) AS total {ACTIVITY_LIST_WHERE}", "status", "status", "type", "type"),
    "activity_by_id": q("SELECT * FROM enforcement_activity WHERE activity_id = ?", "activity_id"),
    "crew_for_activity": q("""
        SELECT * FROM enforcement_assignment WHERE activity_id = ?
        ORDER BY CASE role WHEN 'Team leader' THEN 0 ELSE 1 END, assigned_date""", "activity_id"),
    "crew_member": q("SELECT * FROM enforcement_assignment WHERE activity_id = ? AND traffic_police_id = ?", "activity_id", "officer_id"),
    "crew_count": q("SELECT COUNT(*) AS total FROM enforcement_assignment WHERE activity_id = ?", "activity_id"),
    "violations_for_activity": q("""
        SELECT v.violation_id, v.violation_date, v.description, v.identity_id, t.violation_name, o.outcome_type
        FROM traffic_violation v
        JOIN violation_type t ON t.violation_type_id = v.violation_type_id
        LEFT JOIN enforcement_outcome o ON o.violation_id = v.violation_id
        WHERE v.activity_id = ? ORDER BY v.violation_date""", "activity_id"),
    "violations_for_case": q("""
        SELECT v.violation_id, v.identity_id, v.violation_date, t.violation_name, o.outcome_type
        FROM traffic_violation v
        JOIN violation_type t ON t.violation_type_id = v.violation_type_id
        LEFT JOIN enforcement_outcome o ON o.violation_id = v.violation_id
        WHERE v.case_id = ? ORDER BY v.violation_date""", "case_id"),

    # --- violation list and one violation
    "violation_list": q(f"""
        SELECT * FROM (
            SELECT v.violation_id, v.violation_date, v.case_id, v.activity_id, v.identity_id,
                   t.violation_name, o.outcome_type, a.activity_name,
                   ROW_NUMBER() OVER (ORDER BY v.violation_date DESC) AS rn
            {VIOLATION_LIST_WHERE}
        ) x WHERE rn > ? AND rn <= ? ORDER BY rn""", *VIOLATION_FILTERS, "offset", "end"),
    "violation_count": q(f"SELECT COUNT(*) AS total {VIOLATION_LIST_WHERE}", *VIOLATION_FILTERS),
    "violation_detail": q("""
        SELECT v.*, t.violation_name, t.description AS type_description, a.activity_name, a.status AS activity_status
        FROM traffic_violation v
        JOIN violation_type t ON t.violation_type_id = v.violation_type_id
        LEFT JOIN enforcement_activity a ON a.activity_id = v.activity_id
        WHERE v.violation_id = ?""", "violation_id"),
    "evidence_for_violation": q("SELECT * FROM violation_evidence WHERE violation_id = ? ORDER BY uploaded_at", "violation_id"),
    "evidence_item": q("SELECT * FROM violation_evidence WHERE violation_id = ? AND violation_evidence_id = ?",
                       "violation_id", "evidence_id"),
    "outcomes_for_violation": q("SELECT * FROM enforcement_outcome WHERE violation_id = ? ORDER BY outcome_date", "violation_id"),

    # --- next IDs
    "max_activity_id": q("SELECT MAX(activity_id) AS last_id FROM enforcement_activity"),
    "max_violation_id": q("SELECT MAX(violation_id) AS last_id FROM traffic_violation"),
    "max_violation_evidence_id": q("SELECT MAX(violation_evidence_id) AS last_id FROM violation_evidence"),
    "max_outcome_id": q("SELECT MAX(outcome_id) AS last_id FROM enforcement_outcome"),

    "status_summary": q("SELECT 'Patrols and roadblocks' AS item, status, COUNT(*) AS total FROM enforcement_activity GROUP BY status"),

    **dumps(["violation_type", "enforcement_activity", "enforcement_assignment", "traffic_violation",
             "violation_evidence", "enforcement_outcome"]),
}

ENFORCEMENT_ACTIONS = {
    "insert_activity": q(f"""
        INSERT INTO enforcement_activity (activity_id, activity_name, activity_type, start_time, end_time, latitude, longitude,
                                          description, status, assigned_by_traffic_police_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, NULLIF(?, {N}), 'Planned', ?)""",
        "activity_id", "activity_name", "activity_type", "start_time", "end_time", "latitude", "longitude",
        "description", "assigned_by"),
    "delete_activity": q("DELETE FROM enforcement_activity WHERE activity_id = ?", "activity_id"),
    "set_activity_status": q("""
        UPDATE enforcement_activity SET status = ?, start_time = ?, end_time = ? WHERE activity_id = ?""",
        "status", "start_time", "end_time", "activity_id"),
    "insert_assignment": q("""
        INSERT INTO enforcement_assignment (traffic_police_id, activity_id, assigned_date, role) VALUES (?, ?, ?, ?)""",
        "officer_id", "activity_id", "assigned_date", "role"),
    "delete_assignments": q("DELETE FROM enforcement_assignment WHERE activity_id = ?", "activity_id"),
    "delete_assignment": q("DELETE FROM enforcement_assignment WHERE activity_id = ? AND traffic_police_id = ?",
                           "activity_id", "officer_id"),
    "demote_leaders": q("UPDATE enforcement_assignment SET role = 'Officer' WHERE activity_id = ? AND role = 'Team leader'",
                        "activity_id"),
    # Keep one team leader: the longest-serving officer left on the crew.
    "promote_first": q("""
        UPDATE enforcement_assignment SET role = 'Team leader'
        WHERE activity_id = ? AND traffic_police_id = (
            SELECT traffic_police_id FROM enforcement_assignment WHERE activity_id = ? ORDER BY assigned_date LIMIT 1)""",
        "activity_id", "activity_id"),
    "insert_violation": q(f"""
        INSERT INTO traffic_violation (violation_id, case_id, violation_type_id, identity_id, activity_id, violation_date, description)
        VALUES (?, NULLIF(?, {N}), ?, ?, NULLIF(?, {N}), ?, NULLIF(?, {N}))""",
        "violation_id", "case_id", "violation_type_id", "identity_id", "activity_id", "violation_date", "description"),
    "insert_violation_evidence": q(f"""
        INSERT INTO violation_evidence (violation_evidence_id, violation_id, description, file_path, evidence_type, uploaded_at)
        VALUES (?, ?, NULLIF(?, {N}), ?, ?, ?)""",
        "evidence_id", "violation_id", "description", "file_path", "evidence_type", "uploaded_at"),
    "insert_outcome": q(f"""
        INSERT INTO enforcement_outcome (outcome_id, outcome_type, outcome_date, outcome_status, description,
                                         recorded_by_traffic_police_id, violation_id)
        VALUES (?, ?, ?, ?, NULLIF(?, {N}), ?, ?)""",
        "outcome_id", "outcome_type", "outcome_date", "outcome_status", "description", "recorded_by", "violation_id"),
}


QUERIES = {"reports": REPORTS, "inspections": INSPECTIONS, "enforcement": ENFORCEMENT}
ACTIONS = {"reports": REPORT_ACTIONS, "inspections": INSPECTION_ACTIONS, "enforcement": ENFORCEMENT_ACTIONS}
