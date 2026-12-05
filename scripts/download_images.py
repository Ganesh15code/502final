#!/usr/bin/env python3
"""Download locally hosted, attributed product photos from Wikimedia Commons."""

from __future__ import annotations

import html
import json
import re
import time
import unicodedata
from dataclasses import dataclass
from html.parser import HTMLParser
from pathlib import Path
from typing import Any
from urllib.parse import urljoin, urlsplit

import requests


ROOT = Path(__file__).resolve().parents[1]
SEED_SQL = ROOT / "sql" / "seed.sql"
UPDATE_SQL = ROOT / "sql" / "update_images.sql"
IMAGE_DIR = ROOT / "public" / "assets" / "images" / "products"
CREDITS_JSON = IMAGE_DIR / "credits.json"
COMMONS_API_URL = "https://commons.wikimedia.org/w/api.php"
MAX_IMAGE_BYTES = 500_000
REQUEST_DELAY_SECONDS = 1.0
IMAGE_MIME_EXTENSIONS = {
    "image/jpeg": "jpg",
    "image/png": "png",
    "image/webp": "webp",
}

PRODUCT_ROW_RE = re.compile(
    r"^\s*\(\(SELECT id FROM categories WHERE slug = '([^']+)'\),\s*'((?:''|[^'])*)'"
)
PRODUCT_IMAGE_TAIL_RE = re.compile(
    r"^(?P<prefix>.*,\s*)(?:NULL|'(?:''|[^'])*')(?P<suffix>\s*\)(?:,|;)\s*)$"
)


@dataclass(frozen=True)
class Product:
    category_slug: str
    name: str


class DownloadError(RuntimeError):
    pass


class FatalApiError(DownloadError):
    pass


class CommonsClient:
    def __init__(self) -> None:
        self.session = requests.Session()
        self.session.headers.update(
            {
                "User-Agent": (
                    "EverestCrateImageImporter/1.0 "
                    "(student project; local product image downloads)"
                ),
                "Accept-Encoding": "gzip",
            }
        )
        self.request_count = 0

    def get(
        self,
        url: str,
        *,
        params: dict[str, str | int] | None = None,
        stream: bool = False,
    ) -> requests.Response:
        if self.request_count:
            time.sleep(REQUEST_DELAY_SECONDS)
        self.request_count += 1

        response = self.session.get(
            url,
            params=params,
            timeout=(5, 30),
            stream=stream,
            allow_redirects=False,
        )
        if response.status_code in (429, 503):
            response.close()
            raise FatalApiError(
                "Wikimedia Commons is rate-limiting requests; wait before trying again."
            )
        if response.is_redirect:
            response.close()
            raise DownloadError("Wikimedia Commons returned an unexpected redirect.")

        try:
            response.raise_for_status()
        except requests.HTTPError:
            response.close()
            raise
        return response

    def close(self) -> None:
        self.session.close()


class _TextAndLinkParser(HTMLParser):
    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.text_parts: list[str] = []
        self.links: list[str] = []

    def handle_data(self, data: str) -> None:
        cleaned = data.strip()
        if cleaned:
            self.text_parts.append(cleaned)

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        if tag.lower() != "a":
            return
        href = next((value for name, value in attrs if name.lower() == "href"), None)
        if href:
            absolute_url = urljoin("https://commons.wikimedia.org/", html.unescape(href))
            parsed_url = urlsplit(absolute_url)
            if parsed_url.scheme == "https" and parsed_url.hostname == "commons.wikimedia.org":
                self.links.append(absolute_url)


def _metadata_value(metadata: Any, key: str) -> str:
    if not isinstance(metadata, dict):
        return ""
    entry = metadata.get(key)
    if not isinstance(entry, dict):
        return ""
    value = entry.get("value")
    return value.strip() if isinstance(value, str) else ""


def _plain_text_and_link(value: str) -> tuple[str, str | None]:
    parser = _TextAndLinkParser()
    parser.feed(value)
    parser.close()
    text = " ".join(parser.text_parts)
    return text or html.unescape(value).strip(), parser.links[0] if parser.links else None


def _license_is_reusable(license_name: str) -> bool:
    normalized = re.sub(r"[^a-z0-9]+", " ", license_name.casefold()).strip()
    if any(re.search(rf"\b{term}\b", normalized) for term in ("nc", "nd", "noncommercial", "noderivatives")):
        return False
    return (
        normalized.startswith("cc by ")
        or normalized.startswith("cc by sa ")
        or normalized.startswith("cc0")
        or normalized.startswith("public domain")
        or normalized.startswith("pd ")
    )


def read_products() -> list[Product]:
    if not SEED_SQL.is_file():
        raise SystemExit(f"Seed file not found: {SEED_SQL}")

    products: list[Product] = []
    for line in SEED_SQL.read_text(encoding="utf-8").splitlines():
        match = PRODUCT_ROW_RE.match(line)
        if match:
            products.append(
                Product(
                    category_slug=match.group(1).replace("''", "'"),
                    name=match.group(2).replace("''", "'"),
                )
            )

    if not products:
        raise SystemExit("No product rows were found in sql/seed.sql.")
    if len({product.name for product in products}) != len(products):
        raise SystemExit("Product names in sql/seed.sql must be unique for image updates.")
    return products


def product_query(product: Product) -> str:
    name = product.name.casefold()
    if "orthodox" in name:
        return "Ilam Nepal orthodox black tea"
    if "white tea" in name:
        return "Nepali Himalayan white tea"
    if "timur" in name:
        return "Nepali timur pepper spice"
    if "masala chiya" in name:
        return "Nepali masala chiya tea spices"
    if "cardamom" in name:
        return "Nepali black cardamom pods"
    if "topi" in name:
        return "Nepali Dhaka topi"
    if "scarf" in name:
        return "Nepali Dhaka woven scarf"
    if "beanie" in name:
        return "Himalayan yak wool beanie"
    if "socks" in name:
        return "Himalayan yak wool socks"
    if "singing bowl" in name:
        return "Himalayan singing bowl artisan craft"
    if "lokta" in name:
        return "Nepali handmade lokta paper journal"
    if "felted" in name:
        return "Nepali felted wool yak ornament"
    if "mask" in name:
        return "Nepali carved wooden mask"
    if "discovery gift" in name:
        return "Nepali tea gift set"
    if "welcome gift" in name:
        return "Nepali artisan gift box"
    if product.category_slug == "tea-spices":
        return "Nepali Himalayan tea and spices"
    return "Nepali Himalayan handicraft"


def _photo_details(page: Any) -> dict[str, Any] | None:
    if not isinstance(page, dict):
        return None
    image_info_list = page.get("imageinfo")
    if not isinstance(image_info_list, list) or not image_info_list:
        return None
    image_info = image_info_list[0]
    if not isinstance(image_info, dict):
        return None

    width = image_info.get("width")
    height = image_info.get("height")
    thumbnail_url = image_info.get("thumburl")
    mime_type = image_info.get("thumbmime") or image_info.get("mime")
    description_url = image_info.get("descriptionurl")
    metadata = image_info.get("extmetadata")
    if (
        not isinstance(width, int)
        or not isinstance(height, int)
        or width < height
        or not isinstance(thumbnail_url, str)
        or not isinstance(mime_type, str)
        or mime_type not in IMAGE_MIME_EXTENSIONS
        or not isinstance(description_url, str)
        or urlsplit(description_url).scheme != "https"
        or urlsplit(description_url).hostname != "commons.wikimedia.org"
    ):
        return None

    thumbnail = urlsplit(thumbnail_url)
    if thumbnail.scheme != "https" or thumbnail.hostname != "upload.wikimedia.org":
        return None

    license_name = _metadata_value(metadata, "LicenseShortName")
    license_url = _metadata_value(metadata, "LicenseUrl")
    artist_markup = _metadata_value(metadata, "Artist")
    if not license_name or not _license_is_reusable(license_name):
        return None
    if not license_url:
        license_url = description_url
    license_parts = urlsplit(license_url)
    if license_parts.scheme != "https" or license_parts.hostname not in {
        "creativecommons.org",
        "commons.wikimedia.org",
    }:
        return None

    photographer, photographer_url = _plain_text_and_link(artist_markup)
    if not photographer:
        photographer = "Unknown contributor"
    if not photographer_url:
        photographer_url = description_url

    return {
        "image_url": thumbnail_url,
        "mime_type": mime_type,
        "extension": IMAGE_MIME_EXTENSIONS[mime_type],
        "photo_page_url": description_url,
        "photographer": photographer,
        "photographer_url": photographer_url,
        "license": license_name,
        "license_url": license_url,
    }


def search_photo(client: CommonsClient, query: str) -> dict[str, Any] | None:
    parameters: dict[str, str | int] = {
        "action": "query",
        "format": "json",
        "formatversion": 2,
        "generator": "search",
        "gsrsearch": f"filetype:bitmap {query}",
        "gsrnamespace": 6,
        "gsrlimit": 30,
        "prop": "imageinfo",
        "iiprop": "url|size|mime|extmetadata",
        "iiurlwidth": 640,
        "maxlag": 5,
    }
    with client.get(COMMONS_API_URL, params=parameters) as response:
        try:
            payload = response.json()
        except requests.exceptions.JSONDecodeError as exception:
            raise DownloadError("Wikimedia Commons returned invalid JSON.") from exception

    if not isinstance(payload, dict):
        raise DownloadError("Wikimedia Commons returned an unexpected search response.")
    if isinstance(payload.get("error"), dict):
        error_code = payload["error"].get("code")
        if error_code == "maxlag":
            raise FatalApiError("Wikimedia Commons is busy; wait before trying again.")
        raise DownloadError("Wikimedia Commons could not complete the image search.")

    query_data = payload.get("query")
    pages = query_data.get("pages") if isinstance(query_data, dict) else None
    if not isinstance(pages, list):
        return None
    for page in pages:
        details = _photo_details(page)
        if details is not None:
            return details
    return None


def slugify(value: str) -> str:
    ascii_value = (
        unicodedata.normalize("NFKD", value).encode("ascii", "ignore").decode("ascii")
    )
    slug = re.sub(r"[^a-z0-9]+", "-", ascii_value.casefold()).strip("-")
    if not slug:
        raise DownloadError("A product name could not be converted to a file name.")
    return slug


def _signature_matches(mime_type: str, content: bytes) -> bool:
    if mime_type == "image/jpeg":
        return content.startswith(b"\xff\xd8\xff")
    if mime_type == "image/png":
        return content.startswith(b"\x89PNG\r\n\x1a\n")
    if mime_type == "image/webp":
        return len(content) >= 12 and content[:4] == b"RIFF" and content[8:12] == b"WEBP"
    return False


def download_medium_image(
    client: CommonsClient,
    image_url: str,
    destination: Path,
    expected_mime_type: str,
) -> int:
    temporary_path = destination.with_suffix(destination.suffix + ".part")
    try:
        with client.get(image_url, stream=True) as response:
            content_type = response.headers.get("Content-Type", "").split(";", 1)[0].lower()
            if content_type != expected_mime_type:
                raise DownloadError("Wikimedia Commons returned an unexpected image format.")

            content_length = response.headers.get("Content-Length")
            if content_length is not None:
                try:
                    if int(content_length) >= MAX_IMAGE_BYTES:
                        raise DownloadError("The medium image is not under 500 KB.")
                except ValueError as exception:
                    raise DownloadError("Wikimedia Commons returned an invalid image size.") from exception

            total_bytes = 0
            signature = bytearray()
            with temporary_path.open("wb") as image_file:
                for chunk in response.iter_content(chunk_size=16_384):
                    if not chunk:
                        continue
                    total_bytes += len(chunk)
                    if total_bytes >= MAX_IMAGE_BYTES:
                        raise DownloadError("The medium image is not under 500 KB.")
                    if len(signature) < 12:
                        signature.extend(chunk[: 12 - len(signature)])
                    image_file.write(chunk)

        if not _signature_matches(expected_mime_type, bytes(signature)):
            raise DownloadError("The downloaded file did not match its image format.")
        temporary_path.replace(destination)
        return total_bytes
    finally:
        if temporary_path.exists():
            temporary_path.unlink()


def load_existing_credits() -> list[dict[str, Any]]:
    if not CREDITS_JSON.is_file():
        return []
    try:
        payload = json.loads(CREDITS_JSON.read_text(encoding="utf-8"))
    except json.JSONDecodeError as exception:
        raise SystemExit("credits.json contains invalid JSON.") from exception

    if not isinstance(payload, dict) or not isinstance(payload.get("photos"), list):
        raise SystemExit("credits.json must contain a photos array.")
    return [entry for entry in payload["photos"] if isinstance(entry, dict)]


def sql_quote(value: str) -> str:
    return "'" + value.replace("'", "''") + "'"


def rewrite_seed_sql(products: list[Product], images: dict[str, str | None]) -> None:
    seed_text = SEED_SQL.read_text(encoding="utf-8")
    seed_text, column_updates = re.subn(
        r"(INSERT INTO products\s*\(\s*category_id,\s*name,\s*description,\s*price,\s*stock)"
        r"(?:\s*,\s*image)?(\s*\)\s*VALUES)",
        r"\1, image\2",
        seed_text,
        count=1,
        flags=re.IGNORECASE,
    )
    if column_updates != 1:
        raise SystemExit("Could not locate the product insert columns in sql/seed.sql.")

    output_lines: list[str] = []
    updated_rows = 0
    for line in seed_text.splitlines(keepends=True):
        match = PRODUCT_ROW_RE.match(line)
        if not match:
            output_lines.append(line)
            continue

        product_name = match.group(2).replace("''", "'")
        tail = PRODUCT_IMAGE_TAIL_RE.match(line.rstrip("\r\n"))
        if tail is None:
            raise SystemExit(f"Could not update the image value for {product_name}.")
        image_path = images.get(product_name)
        sql_image = "NULL" if image_path is None else sql_quote(image_path)
        newline = "\r\n" if line.endswith("\r\n") else "\n" if line.endswith("\n") else ""
        output_lines.append(tail.group("prefix") + sql_image + tail.group("suffix") + newline)
        updated_rows += 1

    if updated_rows != len(products):
        raise SystemExit("The number of product rows changed while updating sql/seed.sql.")
    with SEED_SQL.open("w", encoding="utf-8", newline="") as seed_file:
        seed_file.write("".join(output_lines))


def write_update_sql(products: list[Product], images: dict[str, str | None]) -> None:
    statements = [
        "-- Generated by scripts/download_images.py; image files are served locally.",
        "START TRANSACTION;",
    ]
    for product in products:
        image_path = images.get(product.name)
        image_value = "NULL" if image_path is None else sql_quote(image_path)
        statements.append(
            "UPDATE products "
            f"SET image = {image_value} "
            f"WHERE category_id = (SELECT id FROM categories WHERE slug = "
            f"{sql_quote(product.category_slug)}) "
            f"AND name = {sql_quote(product.name)};"
        )
    statements.append("COMMIT;")
    with UPDATE_SQL.open("w", encoding="utf-8", newline="") as update_file:
        update_file.write("\n".join(statements) + "\n")


def write_credits(records: list[dict[str, Any]]) -> None:
    IMAGE_DIR.mkdir(parents=True, exist_ok=True)
    temporary_path = CREDITS_JSON.with_suffix(".json.tmp")
    with temporary_path.open("w", encoding="utf-8", newline="") as credits_file:
        credits_file.write(json.dumps({"photos": records}, ensure_ascii=False, indent=2) + "\n")
    temporary_path.replace(CREDITS_JSON)


def existing_image_path(product: Product, credits: dict[str, dict[str, Any]]) -> str | None:
    product_slug = slugify(product.name)
    for extension in IMAGE_MIME_EXTENSIONS.values():
        image_path = f"/assets/images/products/{product_slug}.{extension}"
        if (IMAGE_DIR / f"{product_slug}.{extension}").is_file():
            record = credits.get(product.name)
            if record is not None and record.get("image_path") == image_path:
                print(f"Skipped existing credited file: {product_slug}.{extension}")
                return image_path
            print(f"Skipped existing local file: {product_slug}.{extension}")
            return image_path
    return None


def main() -> int:
    products = read_products()
    IMAGE_DIR.mkdir(parents=True, exist_ok=True)

    existing_records = load_existing_credits()
    credits_by_product = {
        record.get("product_name"): record
        for record in existing_records
        if isinstance(record.get("product_name"), str)
    }
    image_paths: dict[str, str | None] = {}
    updated_credits: dict[str, dict[str, Any]] = {}
    no_photo: list[str] = []
    failed: list[str] = []
    downloaded: list[tuple[str, str]] = []
    client = CommonsClient()

    try:
        for product_index, product in enumerate(products):
            existing_path = existing_image_path(product, credits_by_product)
            if existing_path is not None:
                image_paths[product.name] = existing_path
                record = credits_by_product.get(product.name)
                if record is not None and record.get("image_path") == existing_path:
                    updated_credits[product.name] = record
                continue

            query = product_query(product)
            try:
                photo = search_photo(client, query)
                if photo is None:
                    image_paths[product.name] = None
                    no_photo.append(product.name)
                    print(f"No photo found: {product.name} (query: {query})")
                    continue

                extension = photo["extension"]
                file_name = f"{slugify(product.name)}.{extension}"
                destination = IMAGE_DIR / file_name
                image_path = f"/assets/images/products/{file_name}"
                if destination.exists():
                    raise DownloadError(
                        f"{file_name} already exists without a matching credit record; "
                        "review it before replacing."
                    )

                size = download_medium_image(
                    client,
                    photo["image_url"],
                    destination,
                    photo["mime_type"],
                )
                image_paths[product.name] = image_path
                updated_credits[product.name] = {
                    "product_name": product.name,
                    "image_path": image_path,
                    "photographer": photo["photographer"],
                    "photographer_url": photo["photographer_url"],
                    "photo_page_url": photo["photo_page_url"],
                    "search_query": query,
                    "license": photo["license"],
                    "license_url": photo["license_url"],
                }
                downloaded.append((product.name, file_name))
                print(f"Downloaded: {product.name} ({size:,} bytes)")
            except FatalApiError as exception:
                print(f"Stopped: {exception}")
                failed.extend(item.name for item in products[product_index:])
                break
            except (requests.RequestException, DownloadError, OSError, KeyError) as exception:
                image_paths[product.name] = None
                failed.append(product.name)
                print(f"Could not download {product.name}: {exception}")
    finally:
        client.close()

    write_credits(list(updated_credits.values()))
    rewrite_seed_sql(products, image_paths)
    write_update_sql(products, image_paths)

    print("\nDownloaded products:")
    print(
        "\n".join(f"- {name}: {file_name}" for name, file_name in downloaded)
        if downloaded
        else "- None"
    )
    print("\nProducts using the placeholder:")
    print("\n".join(f"- {name}" for name in no_photo) if no_photo else "- None")
    if failed:
        print("\nProducts with download errors:")
        print("\n".join(f"- {name}" for name in failed))
        return 1

    print("\nUpdated sql/seed.sql, sql/update_images.sql, and credits.json.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
