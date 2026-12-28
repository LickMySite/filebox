"""Drive catalog coverage using a disposable folder; never touches pre-existing drives."""
import http.cookiejar
import json
import os
from pathlib import Path
import re
import shutil
import tempfile
import unittest
import urllib.error
import urllib.parse
import urllib.request


class DriveCatalogTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.base = os.environ.get("FILEBOX_TEST_URL", "http://localhost/filebox/")
        if urllib.parse.urlparse(cls.base).hostname not in ("localhost", "127.0.0.1", "::1"):
            raise unittest.SkipTest("Drive tests need a folder readable by the local web server.")
        cls.client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        _, _, listing = cls.request("api/drives")
        cls.token = json.loads(listing)["csrf_token"]

    def setUp(self):
        self.root = Path(tempfile.mkdtemp(prefix="filebox-drive-"))
        self.drive_id = None
        self.collection_id = None
        (self.root / "Movies" / "Série été").mkdir(parents=True)
        (self.root / "Music").mkdir()
        (self.root / ".Trashes").mkdir()
        (self.root / "$RECYCLE.BIN").mkdir()
        self.video = b"\x00\x00\x00\x20ftypisom-fixture-video-bytes"
        (self.root / "Movies" / "Série été" / "clip one.MP4").write_bytes(self.video)
        (self.root / "Music" / "song.mp3").write_bytes(b"ID3-audio")
        (self.root / "photo.jpg").write_bytes(b"\xff\xd8\xff-image")
        (self.root / "100%_off.mkv").write_bytes(b"mkv")
        (self.root / "readme.txt").write_bytes(b"plain notes")
        self.html = b"<script>alert(1)</script>"
        (self.root / "Movies" / "page.html").write_bytes(self.html)
        for ignored in ["._photo.jpg", ".Trashes/a.jpg", "$RECYCLE.BIN/b.mp4", "Thumbs.db", "Movies/desktop.ini"]:
            (self.root / ignored).write_bytes(b"ignored")

    def tearDown(self):
        if self.collection_id:
            self.call("DELETE", f"api/collections/{self.collection_id}")
        if self.drive_id:
            self.call("DELETE", f"api/drives/{self.drive_id}")
        shutil.rmtree(self.root, ignore_errors=True)
        shutil.rmtree(str(self.root) + "-away", ignore_errors=True)

    @classmethod
    def request(cls, path, body=None, headers=None, method=None):
        request = urllib.request.Request(urllib.parse.urljoin(cls.base, path), data=body, headers=headers or {}, method=method)
        try:
            response = cls.client.open(request, timeout=60)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.headers, response.read()

    def call(self, method, route, **values):
        status, _, body = self.request(
            route, None if method in ("GET", "DELETE") else json.dumps(values).encode(),
            {"X-CSRF-Token": self.token, "Content-Type": "application/json"}, method=method,
        )
        return status, json.loads(body)

    def files(self, **query):
        status, result = self.call("GET", "api/drive-files?" + urllib.parse.urlencode({"drive": self.drive_id, **query}))
        self.assertEqual(status, 200, result)
        return result

    def add(self):
        status, result = self.call("POST", "api/drives", path=str(self.root), name="Filebox test drive")
        self.assertEqual(status, 201, result)
        self.drive_id = result["drive_id"]
        return result

    def test_scan_browse_stream_and_offline_catalog(self):
        result = self.add()
        self.assertEqual((result["files"], result["videos"], result["audio"], result["images"], result["others"]), (6, 2, 1, 1, 2), result)
        listing = self.files()
        self.assertEqual(listing["total"], 6)
        names = {row["name"]: row for row in listing["files"]}
        self.assertEqual(set(names), {"clip one.MP4", "song.mp3", "photo.jpg", "100%_off.mkv", "readme.txt", "page.html"})
        clip = names["clip one.MP4"]
        self.assertEqual((clip["folder"], clip["kind"], clip["file_size"]), ("Movies/Série été", "video", len(self.video)))
        self.assertTrue(clip["available"])
        self.assertEqual([row["name"] for row in self.files(q="100%")["files"]], ["100%_off.mkv"])
        self.assertEqual([row["name"] for row in self.files(q="été clip")["files"]], ["clip one.MP4"])
        self.assertEqual(self.files(kind="audio")["total"], 1)
        self.assertEqual({row["name"] for row in self.files(kind="other")["files"]}, {"readme.txt", "page.html"})
        self.assertEqual(len(self.files(limit=2, offset=5)["files"]), 1)

        # Other files are downloadable but never rendered inline, even via the preview URL.
        status, headers, body = self.request(names["page.html"]["url"])
        self.assertEqual((status, body, headers["Content-Type"]), (200, self.html, "application/octet-stream"))
        self.assertIn("attachment", headers["Content-Disposition"])

        status, headers, body = self.request(clip["url"])
        self.assertEqual((status, body), (200, self.video))
        self.assertEqual(headers["Content-Type"], "video/mp4")
        self.assertIn("sandbox", headers["Content-Security-Policy"])
        status, headers, body = self.request(clip["url"], headers={"Range": "bytes=4-7"})
        self.assertEqual((status, body, headers["Content-Range"]), (206, self.video[4:8], f"bytes 4-7/{len(self.video)}"))
        _, headers, _ = self.request(clip["download_url"])
        self.assertIn("attachment", headers["Content-Disposition"])

        # Unplugging is simulated by moving the folder away: the list stays, playback stops.
        self.root.rename(str(self.root) + "-away")
        try:
            _, drives = self.call("GET", "api/drives")
            drive = next(row for row in drives["drives"] if row["id"] == self.drive_id)
            self.assertFalse(drive["connected"])
            self.assertEqual(drive["file_count"], 6)
            self.assertEqual(drive["others"], 2)
            offline = self.files()
            self.assertEqual(offline["total"], 6)
            self.assertTrue(all(not row["available"] and row["url"] is None for row in offline["files"]))
            status, headers, body = self.request(clip["url"])
            self.assertEqual(status, 404)
            self.assertIn("not connected", json.loads(body)["message"])
            self.assertEqual(self.call("POST", f"api/drives/{self.drive_id}/scan")[0], 409)
        finally:
            Path(str(self.root) + "-away").rename(self.root)
        self.assertTrue(self.files()["files"][0]["available"])

    def test_movie_details_without_tmdb(self):
        self.add()
        names = {row["name"]: row for row in self.files()["files"]}
        clip, song = names["clip one.MP4"], names["song.mp3"]
        self.assertIsNone(clip["media"])
        self.assertIsNone(song["media"])

        status, info = self.call("GET", f"api/media/status?drive={self.drive_id}")
        self.assertEqual(status, 200, info)
        self.assertEqual(info["pending"], 2)
        if not info["configured"]:
            self.assertEqual(self.call("POST", "api/media/lookup", drive=self.drive_id)[0], 503)
            self.assertEqual(self.call("GET", "api/media/search?type=movie&q=Alien")[0], 503)

        self.assertEqual(self.call("GET", "api/media/search?type=book&q=Alien")[0], 400)
        self.assertEqual(self.call("GET", "api/media/search?type=movie&q=")[0], 400)
        self.assertEqual(self.call("POST", f"api/drive-files/{clip['id']}/media", type="movie", tmdb_id="x")[0], 400)
        self.assertEqual(self.call("POST", f"api/drive-files/{song['id']}/media", ignore=True)[0], 404)
        self.assertEqual(self.call("POST", f"api/drive-files/{clip['id']}/media", ignore=True)[0], 200)
        clip = next(row for row in self.files()["files"] if row["id"] == clip["id"])
        self.assertEqual(clip["media"], {"status": "ignored"})
        self.assertEqual(self.call("GET", f"api/media/status?drive={self.drive_id}")[1]["pending"], 1)

        for name in ["movie-1.jpg", "movie-1.gif", "app.log"]:
            status, headers, body = self.request(f"posters/{name}")
            self.assertEqual(status, 404, name)
            self.assertEqual(headers["Content-Type"], "application/json; charset=utf-8")

    def test_favorites_progress_and_collections_offline(self):
        self.add()
        names = {row["name"]: row for row in self.files()["files"]}
        video, audio, image, other = (names[name] for name in ("clip one.MP4", "song.mp3", "photo.jpg", "readme.txt"))
        self.assertEqual(self.call("PATCH", f"api/drive-files/{video['id']}/state", favorite=True)[0], 200)
        self.assertEqual(self.call("PATCH", f"api/drive-files/{video['id']}/state", progress=42.5)[0], 200)
        self.assertEqual(self.call("PATCH", f"api/drive-files/{audio['id']}/state", progress=12)[0], 404)
        self.assertEqual(self.call("PATCH", f"api/drive-files/{video['id']}/state", progress=-1)[0], 400)
        self.assertEqual(self.call("PATCH", f"api/drive-files/{video['id']}/state", favorite="yes")[0], 400)
        status, created = self.call("POST", "api/collections", name="Filebox test collection")
        self.assertEqual(status, 201, created)
        self.collection_id = created["id"]
        route = f"api/collections/{self.collection_id}"
        self.assertEqual(self.call("PATCH", route, name="Renamed test collection")[0], 200)
        for file in (video, audio, image, video):
            self.assertEqual(self.call("POST", f"{route}/files/{file['id']}", action="add")[0], 200)
        self.assertEqual(self.call("POST", f"{route}/files/{other['id']}", action="add")[0], 404)
        self.assertEqual(self.call("POST", f"{route}/files/{video['id']}", action="invalid")[0], 400)
        self.assertEqual([row["id"] for row in self.files(collection=self.collection_id)["files"]], [video["id"], audio["id"], image["id"]])
        self.assertEqual(self.call("POST", f"{route}/files/{image['id']}", action="up")[0], 200)
        self.assertEqual([row["id"] for row in self.files(collection=self.collection_id)["files"]], [video["id"], image["id"], audio["id"]])
        self.assertEqual([row["id"] for row in self.files(collection=self.collection_id, offset=1, limit=1)["files"]], [image["id"]])
        self.assertEqual(self.files(favorite=1)["total"], 1)
        self.assertEqual(self.files(genre="Nonexistent Filebox Genre")["total"], 0)
        self.assertEqual(self.files(year=2199)["total"], 0)
        self.assertEqual(self.files(rating=9)["total"], 0)
        self.assertEqual(self.call("GET", "api/drive-files?rating=11")[0], 400)
        self.assertEqual(self.call("GET", "api/drive-files?year=invalid")[0], 400)
        self.assertEqual(self.call("GET", "api/drive-filters")[0], 200)

        self.root.rename(str(self.root) + "-away")
        try:
            offline = self.files(collection=self.collection_id)["files"]
            self.assertTrue(all(not row["available"] for row in offline))
            self.assertTrue(offline[0]["favorite"])
            self.assertEqual(offline[0]["progress"], 42.5)
        finally:
            Path(str(self.root) + "-away").rename(self.root)
        self.assertEqual(self.call("POST", f"api/drives/{self.drive_id}/scan")[0], 200)
        self.assertEqual(self.files(favorite=1)["files"][0]["progress"], 42.5)
        self.assertEqual(self.call("POST", f"{route}/files/{image['id']}", action="remove")[0], 200)
        self.assertEqual(self.files(collection=self.collection_id)["total"], 2)
        self.assertEqual(self.call("DELETE", route)[0], 200)
        self.collection_id = None
        self.assertTrue((self.root / "photo.jpg").exists())

    def test_collection_spans_cataloged_drives(self):
        self.add()
        second = Path(tempfile.mkdtemp(prefix="filebox-second-drive-"))
        second_id = None
        try:
            (second / "second.mp3").write_bytes(b"ID3-test")
            status, result = self.call("POST", "api/drives", path=str(second), name="Filebox second test drive")
            self.assertEqual(status, 201, result)
            second_id = result["drive_id"]
            status, result = self.call("POST", "api/collections", name="Filebox cross-drive test")
            self.assertEqual(status, 201, result)
            self.collection_id = result["id"]
            first = next(row for row in self.files()["files"] if row["name"] == "photo.jpg")
            second_file = self.call("GET", f"api/drive-files?drive={second_id}")[1]["files"][0]
            for file in (first, second_file):
                self.assertEqual(self.call("POST", f"api/collections/{self.collection_id}/files/{file['id']}", action="add")[0], 200)
            result = self.call("GET", f"api/drive-files?collection={self.collection_id}")[1]
            self.assertEqual([row["drive_id"] for row in result["files"]], [self.drive_id, second_id])
            self.assertEqual(self.call("DELETE", f"api/drives/{second_id}")[0], 200)
            second_id = None
            result = self.call("GET", f"api/drive-files?collection={self.collection_id}")[1]
            self.assertEqual([row["id"] for row in result["files"]], [first["id"]])
        finally:
            if second_id:
                self.call("DELETE", f"api/drives/{second_id}")
            shutil.rmtree(second, ignore_errors=True)

    def test_rescan_rename_remove_and_validation(self):
        self.add()
        before = {row["name"]: row["id"] for row in self.files()["files"]}
        (self.root / "photo.jpg").unlink()
        (self.root / "readme.txt").unlink()
        (self.root / "Music" / "new.flac").write_bytes(b"fLaC")
        status, result = self.call("POST", f"api/drives/{self.drive_id}/scan")
        self.assertEqual(status, 200, result)
        self.assertEqual((result["files"], result["removed"]), (5, 2), result)
        after = {row["name"]: row["id"] for row in self.files()["files"]}
        self.assertEqual(set(after), {"clip one.MP4", "song.mp3", "100%_off.mkv", "new.flac", "page.html"})
        self.assertEqual(after["clip one.MP4"], before["clip one.MP4"])

        status, result = self.call("POST", "api/drives", path=str(self.root) + os.sep)
        self.assertEqual(status, 200, result)
        self.assertEqual(result["drive_id"], self.drive_id)

        self.assertEqual(self.call("PATCH", f"api/drives/{self.drive_id}", name="Renamed drive")[0], 200)
        self.assertEqual(self.call("PATCH", f"api/drives/{self.drive_id}", name="   ")[0], 400)
        _, drives = self.call("GET", "api/drives")
        self.assertIn("Renamed drive", [row["name"] for row in drives["drives"]])

        self.assertEqual(self.call("POST", "api/drives", path=str(self.root / "missing"))[0], 400)
        self.assertEqual(self.call("POST", "api/drives", path="")[0], 400)
        self.assertEqual(self.call("GET", "api/drive-files?kind=document")[0], 400)
        self.assertEqual(self.call("GET", "api/drive-files?limit=0")[0], 400)
        status, _, _ = self.request("api/drives", json.dumps({"path": str(self.root)}).encode(), {"Content-Type": "application/json"})
        self.assertEqual(status, 403)

        clip = next(row for row in self.files()["files"] if row["name"] == "clip one.MP4")
        status, result = self.call("DELETE", f"api/drives/{self.drive_id}")
        self.assertEqual(status, 200, result)
        self.drive_id = None
        self.assertEqual(self.request(clip["url"])[0], 404)
        self.assertTrue((self.root / "Movies" / "Série été" / "clip one.MP4").exists(), "Removing a drive must not touch its files")

    def test_drives_page_renders(self):
        status, _, body = self.request("drives")
        self.assertEqual(status, 200)
        self.assertIn(b"assets/js/drives.js", body)
        self.assertIn(b'aria-controls="workspaceSidebar"', body)
        self.assertIn(b'id="filterSummary"', body)
        self.assertIn(b'id="clearMovieFilters"', body)
        self.assertEqual(self.request("assets/js/drives.js")[0], 200)
        self.assertEqual(self.request("drive-files/abc")[0], 400)

    def test_gallery_assets_use_current_versions(self):
        _, _, body = self.request("drives")
        root = Path(__file__).resolve().parents[1] / "public"
        for asset in ("assets/js/drives.js", "assets/css/app.css"):
            pattern = rb'["\']([^"\']*' + re.escape(asset.encode()) + rb'\?v=(\d+))["\']'
            match = re.search(pattern, body)
            self.assertIsNotNone(match, asset)
            self.assertEqual(int(match.group(2)), int((root / asset).stat().st_mtime))
            self.assertEqual(self.request(match.group(1).decode())[0], 200, asset)


if __name__ == "__main__":
    unittest.main()
