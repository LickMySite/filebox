"""Local HTTP integration coverage; fixtures never touch pre-existing records."""
import http.cookiejar
import io
import json
import os
from pathlib import Path
import shutil
import subprocess
import unittest
import urllib.error
import urllib.parse
import urllib.request
import uuid
import wave


class FileboxTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.base = os.environ.get("FILEBOX_TEST_URL", "http://localhost/filebox/")
        cls.client = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
        )
        _, _, listing = cls.request("api/items")
        cls.token = json.loads(listing)["csrf_token"]
        cls.created = set()

    @classmethod
    def tearDownClass(cls):
        for item_id in cls.created.copy():
            cls.post("delete", id=item_id)

    @classmethod
    def request(cls, path, body=None, headers=None, method=None):
        request = urllib.request.Request(
            urllib.parse.urljoin(cls.base, path), data=body, headers=headers or {}, method=method
        )
        try:
            response = cls.client.open(request, timeout=20)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.headers, response.read()

    @classmethod
    def post(cls, action, **values):
        method, path = {
            "add_note": ("POST", "api/notes"),
            "update_note": ("PATCH", f"api/items/{values.get('id', '')}"),
            "update_item": ("PATCH", f"api/items/{values.get('id', '')}"),
            "delete": ("DELETE", f"api/items/{values.get('id', '')}"),
            "upload": ("POST", "api/files"),
        }.get(action, ("POST", "api/unknown"))
        status, _, body = cls.request(
            path,
            None if method == "DELETE" else json.dumps(values).encode(),
            {"X-CSRF-Token": cls.token, "Content-Type": "application/json"},
            method=method,
        )
        result = json.loads(body)
        if result.get("id"):
            cls.created.add(result["id"])
        if action == "delete" and result.get("success"):
            cls.created.discard(values["id"])
        return status, result

    @classmethod
    def upload(cls, name, content, mime="application/octet-stream"):
        boundary = uuid.uuid4().hex
        body = (
            f"--{boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{name}\"\r\n"
            f"Content-Type: {mime}\r\n\r\n"
        ).encode() + content + f"\r\n--{boundary}--\r\n".encode()
        status, _, raw = cls.request(
            "api/files", body,
            {"Content-Type": f"multipart/form-data; boundary={boundary}", "X-CSRF-Token": cls.token},
        )
        data = json.loads(raw)
        if data.get("id"):
            cls.created.add(data["id"])
        return status, data

    def test_text_upload_preview_ranges_rename_delete(self):
        content = b"Filebox integration fixture\nSecond line\n"
        status, result = self.upload("filebox-test.txt", content, "text/html")
        self.assertEqual(status, 201, result)
        item_id = result["id"]
        status, headers, body = self.request(f"files/{item_id}")
        self.assertEqual(status, 200)
        self.assertEqual(body, content)
        self.assertTrue(headers["Content-Type"].startswith("text/plain"))
        self.assertEqual(headers["X-Content-Type-Options"], "nosniff")
        status, headers, body = self.request(f"files/{item_id}", headers={"Range": "bytes=0-6"})
        self.assertEqual(status, 206)
        self.assertEqual(body, content[:7])
        self.assertEqual(headers["Content-Range"], f"bytes 0-6/{len(content)}")
        status, _, body = self.request(f"files/{item_id}", headers={"Range": "bytes=-5"})
        self.assertEqual(status, 206)
        self.assertEqual(body, content[-5:])
        for invalid in ["bytes=999999-", "bytes=0-1,3-4", "bytes=-0"]:
            self.assertEqual(self.request(f"files/{item_id}", headers={"Range": invalid})[0], 416)
        status, headers, body = self.request(f"files/{item_id}", method="HEAD")
        self.assertEqual(status, 200)
        self.assertEqual(body, b"")
        self.assertEqual(int(headers["Content-Length"]), len(content))
        status, headers, body = self.request(f"files/{item_id}", headers={"Range": "bytes=0-6"}, method="HEAD")
        self.assertEqual(status, 200)
        self.assertEqual(int(headers["Content-Length"]), len(content))
        self.assertEqual(body, b"")
        status, result = self.post("update_item", id=item_id, new_name="renamed.txt", notes="Attached note")
        self.assertEqual(status, 200, result)
        _, headers, body = self.request(f"files/{item_id}/download")
        self.assertIn("attachment", headers["Content-Disposition"])
        self.assertIn("renamed.txt", headers["Content-Disposition"])
        self.assertEqual(body, content)
        self.assertEqual(self.post("delete", id=item_id)[0], 200)
        self.assertEqual(self.request(f"files/{item_id}")[0], 404)
        self.assertEqual(self.post("delete", id=item_id)[0], 404)

    def test_notes_validation_and_atomic_edit(self):
        self.assertEqual(self.post("add_note", notes="   ")[0], 400)
        status, result = self.post("add_note", notes="A test note <script>alert(1)</script>")
        self.assertEqual(status, 201, result)
        item_id = result["id"]
        self.assertEqual(self.post("update_note", id=item_id, notes="Updated note")[0], 200)
        self.assertEqual(self.post("update_note", id=item_id, notes="")[0], 400)
        self.assertEqual(self.post("update_note", id=-1, notes="Invalid")[0], 400)
        self.assertEqual(self.post("delete", id=item_id)[0], 200)

    def test_direct_storage_denied_and_active_content_inert(self):
        content = b"<?php echo 'should not execute'; ?>"
        status, result = self.upload("filebox-test.php", content, "image/png")
        self.assertEqual(status, 201, result)
        item_id = result["id"]
        _, _, raw = self.request("api/items")
        listing = json.loads(raw)
        item = next(row for row in listing["files"] if row["id"] == item_id)
        self.assertNotIn("filename", item)
        self.assertNotIn("file_path", item)
        self.assertNotEqual(item["file_type"], "image/png")
        self.assertEqual(self.request("storage/uploads/test.bin")[0], 404)
        status, headers, body = self.request(f"files/{item_id}")
        self.assertEqual(status, 200)
        self.assertEqual(body, content)
        self.assertIn("sandbox", headers["Content-Security-Policy"])
        self.assertTrue("attachment" in headers["Content-Disposition"] or headers["Content-Type"].startswith("text/plain"))
        self.assertEqual(self.post("update_item", id=item_id, new_name="../bad.php", notes="")[0], 400)
        for path in ["config/app.php", "config/local.php", "database/schema.sql", "app/Application.php", "bootstrap/app.php",
                     "resources/views/library.php", "tests/test_system.py", "vendor/autoload.php", "composer.json",
                     "composer.lock", "storage/logs/app.log", ".gitignore"]:
            self.assertEqual(self.request(path)[0], 404, path)
        self.assertEqual(self.post("delete", id=item_id)[0], 200)

    def test_empty_file_and_truncated_text(self):
        status, result = self.upload("empty.txt", b"")
        self.assertEqual(status, 201, result)
        self.assertEqual(self.request(f"files/{result['id']}")[2], b"")
        self.assertEqual(self.request(f"files/{result['id']}", headers={"Range": "bytes=0-1"})[0], 416)
        content = b"Long text fixture\n" * 20000
        status, result = self.upload("large.txt", content)
        self.assertEqual(status, 201, result)
        status, _, body = self.request(f"files/{result['id']}", headers={"Range": "bytes=0-262143"})
        self.assertEqual(status, 206)
        self.assertEqual(len(body), 262144)
        self.assertEqual(body, content[:262144])

    def test_pdf_audio_and_media_classification(self):
        audio = io.BytesIO()
        with wave.open(audio, "wb") as output:
            output.setnchannels(1)
            output.setsampwidth(2)
            output.setframerate(8000)
            output.writeframes(b"\0\0" * 8000)
        fixtures = [
            ("test.pdf", b"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n", "pdf"),
            ("test.wav", audio.getvalue(), "audio"),
            ("test.mp4", b"\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41", "video"),
            ("test.zip", b"PK\x03\x04" + b"\0" * 64, "other"),
        ]
        for filename, content, kind in fixtures:
            status, result = self.upload(filename, content)
            self.assertEqual(status, 201, result)
            _, _, listing = self.request("api/items")
            row = next(item for item in json.loads(listing)["files"] if item["id"] == result["id"])
            self.assertEqual(row["kind"], kind, row)
            status, headers, body = self.request(row["url"])
            self.assertEqual(status, 200)
            self.assertEqual(body, content)
            self.assertIn("attachment" if kind == "other" else "inline", headers["Content-Disposition"])

    def test_csrf_methods_and_invalid_input(self):
        status, headers, _ = self.request("api/notes")
        self.assertEqual(status, 405)
        self.assertEqual(headers["Allow"], "POST")
        status, _, _ = self.request(
            "api/notes", json.dumps({"notes": "invalid token"}).encode(), {"Content-Type": "application/json"}
        )
        self.assertEqual(status, 403)
        self.assertEqual(self.post("unknown_action")[0], 404)
        self.assertEqual(self.post("upload")[0], 400)
        self.assertEqual(self.request("files/invalid")[0], 400)

    def test_missing_stored_file_can_be_removed(self):
        if not self.base.startswith("http://localhost/filebox/"):
            self.skipTest("This fixture requires the local workspace storage directory.")
        directory = Path(__file__).resolve().parents[1] / "storage" / "uploads"
        before = set(directory.glob("*.bin"))
        status, result = self.upload("filebox-missing-fixture.txt", b"Disposable fixture")
        self.assertEqual(status, 201, result)
        _, _, body = self.request("api/items")
        row = next(item for item in json.loads(body)["files"] if item["id"] == result["id"])
        new_files = set(directory.glob("*.bin")) - before
        self.assertEqual(len(new_files), 1)
        stored = new_files.pop()
        self.assertRegex(stored.name, r"^[a-f0-9]{40}\.bin$")
        stored.unlink()
        self.assertEqual(self.request(row["url"])[0], 404)
        status, result = self.post("delete", id=row["id"])
        self.assertEqual(status, 200, result)
        self.assertIn("already missing", result["message"])

    def test_clean_routes_assets_and_json_errors(self):
        status, _, body = self.request("")
        self.assertEqual(status, 200)
        self.assertIn(b'name="app-base"', body)
        self.assertIn(b'aria-controls="workspaceSidebar"', body)
        for asset in ["assets/css/app.css", "assets/js/app.js", "assets/js/shell.js", "assets/vendor/font-awesome/css/all.min.css",
                      "assets/vendor/font-awesome/webfonts/fa-solid-900.woff2"]:
            self.assertEqual(self.request(asset)[0], 200, asset)
        for path in ["dashboard.php", "handler.php", "file.php", "no-such-page", "assets/no-such-file.css"]:
            self.assertEqual(self.request(path)[0], 404, path)
        for body in [b"{bad", b"[]", b"null"]:
            status, _, raw = self.request(
                "api/notes", body,
                {"Content-Type": "application/json", "X-CSRF-Token": self.token}
            )
            self.assertEqual(status, 400)
            self.assertFalse(json.loads(raw)["success"])
        self.assertEqual(self.post("add_note", notes=None)[0], 400)
        _, result = self.post("add_note", notes="Patch fixture")
        item_id = result["id"]
        status, _ = self.post("update_note", id=item_id)
        self.assertEqual(status, 400)
        self.assertEqual(self.request(f"files/{item_id}")[0], 404)

    def test_navigation_toggle_persists_and_handles_blocked_storage(self):
        node = shutil.which("node")
        if not node:
            self.skipTest("Node.js is needed to exercise the navigation script.")
        script = r"""
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const code = fs.readFileSync(process.argv[1], 'utf8');
const saved = new Map();
function page(blocked = false) {
    const sidebar = {hidden: false};
    const toggle = {hidden: true, attrs: {}, setAttribute(k, v) { this.attrs[k] = v; },
        addEventListener(name, callback) { this.click = callback; }};
    const storage = {
        getItem(key) { if (blocked) throw Error('blocked'); return saved.get(key) || null; },
        setItem(key, value) { if (blocked) throw Error('blocked'); saved.set(key, value); }
    };
    vm.runInNewContext(code, {document: {getElementById(id) {
        return id === 'workspaceSidebar' ? sidebar : toggle;
    }}, localStorage: storage});
    return {sidebar, toggle};
}
const first = page();
assert.strictEqual(first.toggle.hidden, false);
assert.strictEqual(first.toggle.attrs['aria-expanded'], 'true');
first.toggle.click();
assert.strictEqual(first.sidebar.hidden, true);
assert.strictEqual(first.toggle.attrs['aria-expanded'], 'false');
const next = page();
assert.strictEqual(next.sidebar.hidden, true);
next.toggle.click();
assert.strictEqual(page().sidebar.hidden, false);
const unavailable = page(true);
unavailable.toggle.click();
assert.strictEqual(unavailable.sidebar.hidden, true);
"""
        source = Path(__file__).resolve().parents[1] / "public" / "assets" / "js" / "shell.js"
        result = subprocess.run([node, "-e", script, str(source)], capture_output=True, text=True)
        self.assertEqual(result.returncode, 0, result.stderr)


if __name__ == "__main__":
    unittest.main()
