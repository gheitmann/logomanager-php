"""Read-only export from an existing SQL Server, never from the live MDF itself.

Usage: set MSSQL_CONNECTION_STRING, then python export-mssql.py export.json
Requires pyodbc and Microsoft ODBC Driver 18 for SQL Server.
The output contains password hashes and private user data: keep it outside public/.
"""
import datetime
import json
import os
from pathlib import Path
import sys
import uuid

TABLES = {
    "repositories": ("repositorys", "repositories"), "users": ("users",),
    "roles": ("roles",), "suggestions": ("suggestions",), "channels": ("channels",),
    "logos": ("logos", "logoes"), "aliases": ("aliases",), "providers": ("providers",), "messages": ("messages",),
}
FIELDS = {
    "repositories": ["id"], "users": ["id", "login", "password", "email", "info"],
    "roles": ["id", "name"], "suggestions": ["id", "state", "created", "last_modified"],
    "channels": ["id", "name", "website", "region_code", "type", "description"],
    "logos": ["id", "name", "origin", "width", "height", "size_in_bytes", "last_modified"],
    "aliases": ["id", "name", "created"], "providers": ["id", "name", "info", "type"],
    "messages": ["id", "created", "text"],
}
JOINS = {
    frozenset(["users", "roles"]): ("user_roles", {"users": "user_id", "roles": "role_id"}),
    frozenset(["channels", "logos"]): ("channel_logos", {"channels": "channel_id", "logos": "logo_id"}),
    frozenset(["aliases", "providers"]): ("alias_providers", {"aliases": "alias_id", "providers": "provider_id"}),
}
FK_NAMES = {"repositories": "repository_id", "users": "user_id", "suggestions": "suggestion_id", "channels": "channel_id"}

def norm(s):
    return s.replace("_", "").lower()

def ident(s):
    return "[" + s.replace("]", "]]") + "]"

def value(v):
    if isinstance(v, datetime.datetime):
        return v.strftime("%Y-%m-%d %H:%M:%S")
    if isinstance(v, uuid.UUID):
        return str(v)
    if isinstance(v, (bytes, bytearray)):
        raise ValueError("Unexpected binary column; inspect the schema before exporting.")
    return v

def export(connection, output):
    cursor = connection.cursor()
    cursor.execute("SET TRANSACTION ISOLATION LEVEL SERIALIZABLE")
    table_rows = cursor.execute("SELECT object_id, SCHEMA_NAME(schema_id), name FROM sys.tables WHERE is_ms_shipped=0").fetchall()
    metadata = {r[0]: (r[1], r[2]) for r in table_rows}
    mapping = {}
    for canonical, variants in TABLES.items():
        matches = [tid for tid, (_, name) in metadata.items() if name.lower() in variants]
        if len(matches) != 1:
            raise ValueError(f"Expected one source table for {canonical}, found {len(matches)}. Inspect actual schema.")
        mapping[matches[0]] = canonical
    foreign = cursor.execute("""SELECT fk.parent_object_id, pc.name, fk.referenced_object_id
        FROM sys.foreign_key_columns fk JOIN sys.columns pc
        ON pc.object_id=fk.parent_object_id AND pc.column_id=fk.parent_column_id""").fetchall()
    fks = {}
    for tid, col, target in foreign:
        fks.setdefault(tid, []).append((col, target))
    tables = {name: [] for name in list(TABLES) + ["user_roles", "channel_logos", "alias_providers"]}
    for tid, canonical in mapping.items():
        schema, table = metadata[tid]
        rows = cursor.execute(f"SELECT * FROM {ident(schema)}.{ident(table)}")
        columns = [d[0] for d in rows.description]
        names = {norm(c): c for c in columns}
        column_map = {}
        for field in FIELDS[canonical]:
            if norm(field) not in names:
                raise ValueError(f"Missing source column {canonical}.{field}")
            column_map[names[norm(field)]] = field
        for col, target in fks.get(tid, []):
            target_name = mapping.get(target)
            if target_name not in FK_NAMES:
                raise ValueError(f"Unexpected foreign key {table}.{col}; inspect actual schema.")
            name = "creator_id" if canonical == "logos" and target_name == "users" else FK_NAMES[target_name]
            if name in column_map.values():
                raise ValueError(f"Ambiguous foreign key {table}.{col}")
            column_map[col] = name
        unknown = set(columns) - set(column_map)
        if unknown:
            raise ValueError(f"Unmapped source columns in {table}: {', '.join(sorted(unknown))}. Inspect actual schema before migrating.")
        for raw in rows.fetchall():
            record = {column_map[col]: value(raw[i]) for i, col in enumerate(columns) if col in column_map}
            tables[canonical].append(record)
    found_joins = set()
    for tid, links in fks.items():
        if tid in mapping:
            continue
        targets = frozenset(mapping.get(target) for _, target in links)
        if targets not in JOINS:
            continue
        name, keys = JOINS[targets]
        if name in found_joins or len(links) != 2:
            raise ValueError(f"Ambiguous join table for {name}")
        found_joins.add(name)
        schema, table = metadata[tid]
        rows = cursor.execute(f"SELECT * FROM {ident(schema)}.{ident(table)}")
        columns = [d[0] for d in rows.description]
        for raw in rows.fetchall():
            tables[name].append({keys[mapping[target]]: value(raw[columns.index(col)]) for col, target in links})
    if found_joins != {"user_roles", "channel_logos", "alias_providers"}:
        raise ValueError("Not all relationship tables identified. Export stopped; inspect actual schema.")
    connection.rollback()  # End the read transaction; no source writes.
    output = Path(output)
    temporary = output.with_suffix(output.suffix + ".tmp")
    with temporary.open("x", encoding="utf-8") as f:
        os.chmod(temporary, 0o600)
        json.dump({"format": "logomanager-v1", "tables": tables}, f, ensure_ascii=False, indent=2)
    temporary.replace(output)
    for table, rows in tables.items():
        print(f"{table}: {len(rows)}")

if __name__ == "__main__":
    if len(sys.argv) != 2 or not os.environ.get("MSSQL_CONNECTION_STRING"):
        sys.exit("Set MSSQL_CONNECTION_STRING and provide an output JSON filename.")
    import pyodbc
    with pyodbc.connect(os.environ["MSSQL_CONNECTION_STRING"], autocommit=False) as connection:
        export(connection, sys.argv[1])
