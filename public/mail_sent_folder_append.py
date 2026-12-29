#!/usr/bin/env python3
"""Append a sent-mail copy into the mailbox Sent folder (IMAP).

Usage:
  python3 mail_sent_folder_append.py \\
    --host mail.privateemail.com \\
    --user support@bigstarvoice.online \\
    --password '...' \\
    --from-email support@bigstarvoice.online \\
    --from-name 'Big Star Support Team' \\
    --to client@example.com \\
    --subject 'Subject' \\
    --html-file /tmp/body.html
"""

from __future__ import annotations

import argparse
import json
import ssl
import sys
import time
from email.header import Header
from email.mime.multipart import MIMEMultipart
from email.mime.text import MIMEText
from email.utils import formatdate, make_msgid

try:
    import imaplib
except ImportError:
    print(json.dumps({"ok": False, "message": "imaplib_missing"}))
    sys.exit(0)


def build_message(
    from_email: str,
    from_name: str,
    to_email: str,
    subject: str,
    html: str,
) -> bytes:
    plain = " ".join(html.replace("<br>", "\n").replace("<br/>", "\n").split())
    # strip tags lightly
    import re

    plain = re.sub(r"<[^>]+>", " ", html)
    plain = re.sub(r"\s+", " ", plain).strip() or " "

    root = MIMEMultipart("alternative")
    root["Subject"] = Header(subject, "utf-8")
    root["From"] = f"{Header(from_name, 'utf-8')} <{from_email}>"
    root["To"] = to_email
    root["Date"] = formatdate(localtime=False, usegmt=True)
    domain = from_email.split("@")[-1] if "@" in from_email else "localhost"
    root["Message-ID"] = make_msgid(domain=domain)
    root.attach(MIMEText(plain, "plain", "utf-8"))
    root.attach(MIMEText(html, "html", "utf-8"))
    return root.as_bytes()


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--host", required=True)
    parser.add_argument("--user", required=True)
    parser.add_argument("--password", required=True)
    parser.add_argument("--from-email", required=True)
    parser.add_argument("--from-name", default="")
    parser.add_argument("--to", required=True)
    parser.add_argument("--subject", required=True)
    parser.add_argument("--html-file", required=True)
    args = parser.parse_args()

    try:
        with open(args.html_file, "r", encoding="utf-8") as fh:
            html = fh.read()
        raw = build_message(
            args.from_email,
            args.from_name or args.from_email,
            args.to,
            args.subject,
            html,
        )
        client = imaplib.IMAP4_SSL(args.host, 993, ssl_context=ssl.create_default_context())
        client.login(args.user, args.password)
        typ, data = client.append("Sent", "\\Seen", None, raw)
        client.logout()
        ok = typ == "OK"
        print(json.dumps({"ok": ok, "message": "saved_to_Sent" if ok else str(data)}))
        return 0
    except Exception as exc:  # noqa: BLE001
        print(json.dumps({"ok": False, "message": f"{type(exc).__name__}: {exc}"}))
        return 0


if __name__ == "__main__":
    raise SystemExit(main())
