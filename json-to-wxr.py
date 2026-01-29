#!/usr/bin/env python3
"""
fred-json-to-wxr.py

The Fred Report JSON -> WordPress WXR (XML)

Hard-coded for your project:
- Input folder:  ./json_articles/*.json
- Output folder: ./xml-wordpress-files/*.xml
- Site URL:      https://thefredreport.com
- Blog title:    Fred Report Articles

IMPORTANT (your JSON sample):
- `category` is a NUMERIC category ID (string), e.g. "25"
  So we map category IDs -> real WP category names + slugs (below).
- `description` and `body` are HTML-escaped (e.g. &lt;p&gt;...), so we unescape them.

How to use:
1) Put JSON files in ./json_articles
2) Run: python fred-json-to-wxr.py
3) Import generated XML files in WP Tools -> Import -> WordPress

"""

import json
import re
import sys
import html
import datetime
from pathlib import Path
from typing import Any, Dict, List, Tuple
from xml.dom import minidom


SITE_URL = "https://thefredreport.com"
BLOG_TITLE = "Fred Report Articles"

IN_DIR = Path("./json_articles/remaining_reports")
OUT_DIR = Path("./xml-wordpress-files/remaining_reports")


# -------------------------------------------------------------------
# CATEGORY ID -> Category Name (from neuron_categories.csv)
# JSON `category` field contains these numeric IDs as strings.
# -------------------------------------------------------------------
CATEGORY_ID_TO_NAME = {
    "17": "Weekly Report",
    "20": "Model Portfolios",
    "21": "Timing Models",
    "22": "Large Cap Sector Portfolio",
    "23": "Small Cap Sector Portfolio",
    "25": "Monthly Report",
    "27": "FRED Alert!",  # CSV says "FREDAlert!" (no space) but WP category is "FRED Alert!"
    "28": "Conference Call and Chartbook",
    "31": "Special Research Articles",
    "33": "Sector Review",
    "34": "Bucket List",
    "35": "Non-correlated Portfolio",
}

# Optional: force slugs to match your WP slugs exactly
CATEGORY_NAME_TO_SLUG = {
    "Bucket List": "bucket-list",
    "Conference Call and Chartbook": "conference-call-and-chartbook",
    "FRED Alert!": "fred-alert",
    "Large Cap Sector Portfolio": "large-cap-sector-portfolio",
    "Model Portfolios": "model-portfolios",
    "Monthly Report": "monthly-report",
    "Non-correlated Portfolio": "non-correlated-portfolio",
    "Sector Review": "sector-review",
    "Small Cap Sector Portfolio": "small-cap-sector-portfolio",
    "Special Research Articles": "special-research-articles",
    "Timing Models": "timing-models",
    "Weekly Report": "weekly-report",
}


def slugify(s: str) -> str:
    s = (s or "").strip().lower()
    s = re.sub(r"[^a-z0-9]+", "-", s)
    return s.strip("-") or "item"


def category_slug(name: str) -> str:
    return CATEGORY_NAME_TO_SLUG.get(name, slugify(name))


def parse_dt(value: Any) -> datetime.datetime:
    if not value:
        return datetime.datetime(1970, 1, 1, 0, 0, 0)
    s = str(value).strip()
    for fmt in ("%Y-%m-%d %H:%M:%S", "%Y-%m-%d", "%Y/%m/%d %H:%M:%S"):
        try:
            return datetime.datetime.strptime(s, fmt)
        except Exception:
            pass
    try:
        return datetime.datetime.fromisoformat(s)
    except Exception:
        return datetime.datetime(1970, 1, 1, 0, 0, 0)


def ymdhms(value: Any) -> str:
    return parse_dt(value).strftime("%Y-%m-%d %H:%M:%S")


def rfc822(dt: datetime.datetime) -> str:
    return dt.strftime("%a, %d %b %Y %H:%M:%S +0000")


def safe_int(v: Any, default: int = 0) -> int:
    if v is None:
        return default
    if isinstance(v, int):
        return v
    s = str(v).strip()
    if not s:
        return default
    try:
        return int(s)
    except Exception:
        m = re.search(r"(-?\d+)", s)
        return int(m.group(1)) if m else default


def decode_html(s: Any) -> str:
    """
    Your JSON fields contain HTML entities (e.g. &lt;p&gt;).
    Also sometimes contain literal "\\n".
    """
    if s is None:
        return ""
    s = str(s)
    s = s.replace("\\n", "\n")
    return html.unescape(s)


def make_text(
    doc: minidom.Document, tag: str, text: str = "", cdata: bool = False
) -> minidom.Element:
    el = doc.createElement(tag)
    if cdata:
        el.appendChild(doc.createCDATASection(text or ""))
    else:
        el.appendChild(doc.createTextNode(text or ""))
    return el


def extract_category(row):
    raw_id = str(row.get("category") or "").strip()
    name = CATEGORY_ID_TO_NAME.get(raw_id, "Uncategorized")
    slug = CATEGORY_NAME_TO_SLUG.get(name, slugify(name))
    return name, slug


def extract_tags(row: Dict[str, Any]) -> List[str]:
    """
    If you later have tags, support:
    - symbols: "AAPL,MSFT"
    - tags: list or comma string
    """
    tags: List[str] = []

    symbols = row.get("symbols")
    if isinstance(symbols, str) and symbols.strip():
        tags.extend([t.strip() for t in symbols.split(",") if t.strip()])

    tval = row.get("tags")
    if isinstance(tval, list):
        tags.extend([str(t).strip() for t in tval if str(t).strip()])
    elif isinstance(tval, str) and tval.strip():
        tags.extend([t.strip() for t in tval.split(",") if t.strip()])

    # de-dup preserving order
    out: List[str] = []
    seen = set()
    for t in tags:
        k = t.lower()
        if k not in seen:
            seen.add(k)
            out.append(t)
    return out


def build_wxr(items: List[Dict[str, Any]]) -> minidom.Document:
    doc = minidom.Document()

    rss = doc.createElement("rss")
    rss.setAttribute("version", "2.0")
    rss.setAttribute("xmlns:excerpt", "http://wordpress.org/export/1.2/excerpt/")
    rss.setAttribute("xmlns:content", "http://purl.org/rss/1.0/modules/content/")
    rss.setAttribute("xmlns:wfw", "http://wellformedweb.org/CommentAPI/")
    rss.setAttribute("xmlns:dc", "http://purl.org/dc/elements/1.1/")
    rss.setAttribute("xmlns:wp", "http://wordpress.org/export/1.2/")
    doc.appendChild(rss)

    channel = doc.createElement("channel")
    rss.appendChild(channel)

    channel.appendChild(make_text(doc, "title", BLOG_TITLE))
    channel.appendChild(make_text(doc, "link", SITE_URL))
    channel.appendChild(
        make_text(doc, "description", "Imported Fred Report articles from JSON")
    )
    channel.appendChild(make_text(doc, "language", "en"))
    channel.appendChild(make_text(doc, "wp:wxr_version", "1.2"))
    channel.appendChild(make_text(doc, "wp:base_site_url", SITE_URL))
    channel.appendChild(make_text(doc, "wp:base_blog_url", SITE_URL))

    # Collect unique categories/tags for term declarations
    categories: Dict[str, str] = {}  # slug -> name
    tags: Dict[str, str] = {}  # slug -> name

    for row in items:
        cat_name, cat_slug = extract_category(row)
        categories[cat_slug] = cat_name
        for t in extract_tags(row):
            tags[slugify(t)] = t

    # Emit wp:category definitions (helps WP importer create terms)
    term_id = 1
    for cat_slug, cat_name in sorted(categories.items()):
        wp_cat = doc.createElement("wp:category")
        channel.appendChild(wp_cat)
        wp_cat.appendChild(make_text(doc, "wp:term_id", str(term_id)))
        wp_cat.appendChild(make_text(doc, "wp:category_nicename", cat_slug))
        cn = doc.createElement("wp:cat_name")
        cn.appendChild(doc.createCDATASection(cat_name))
        wp_cat.appendChild(cn)
        wp_cat.appendChild(make_text(doc, "wp:category_parent", ""))
        wp_cat.appendChild(make_text(doc, "wp:category_description", ""))
        term_id += 1

    # Emit wp:tag definitions (optional)
    for tag_slug, tag_name in sorted(tags.items()):
        wp_tag = doc.createElement("wp:tag")
        channel.appendChild(wp_tag)
        wp_tag.appendChild(make_text(doc, "wp:term_id", str(term_id)))
        wp_tag.appendChild(make_text(doc, "wp:tag_slug", tag_slug))
        tn = doc.createElement("wp:tag_name")
        tn.appendChild(doc.createCDATASection(tag_name))
        wp_tag.appendChild(tn)
        wp_tag.appendChild(make_text(doc, "wp:tag_description", ""))
        term_id += 1

    # Emit items
    for row in items:
        pid = safe_int(row.get("id"), 0)
        title = (row.get("title") or "").strip()
        slug = (row.get("shortname") or "").strip() or slugify(title) or f"post-{pid}"

        desc = decode_html(row.get("description"))
        body = decode_html(row.get("body"))

        published_raw = row.get("published") or row.get("created") or ""
        modified_raw = row.get("modified") or published_raw
        dt_pub = parse_dt(published_raw)

        # Your JSON: state "2" looks like publish in your sample
        status = (
            "publish"
            if str(row.get("state") or "2") in ("1", "2", "publish", "published")
            else "draft"
        )

        cat_name, cat_slug = extract_category(row)
        tag_list = extract_tags(row)

        item = doc.createElement("item")
        channel.appendChild(item)

        item.appendChild(make_text(doc, "title", title))
        item.appendChild(make_text(doc, "link", f"{SITE_URL}/{slug}/"))
        item.appendChild(make_text(doc, "pubDate", rfc822(dt_pub)))
        item.appendChild(make_text(doc, "dc:creator", "The Fred Report"))

        guid = make_text(doc, "guid", f"{SITE_URL}/?p={pid}")
        guid.setAttribute("isPermaLink", "false")
        item.appendChild(guid)

        # MUST be CDATA (contains HTML)
        item.appendChild(make_text(doc, "description", desc, cdata=True))
        item.appendChild(make_text(doc, "content:encoded", body, cdata=True))

        item.appendChild(make_text(doc, "wp:post_id", str(pid)))
        item.appendChild(make_text(doc, "wp:post_date", ymdhms(published_raw)))
        item.appendChild(make_text(doc, "wp:post_date_gmt", ymdhms(published_raw)))
        item.appendChild(make_text(doc, "wp:post_modified", ymdhms(modified_raw)))
        item.appendChild(make_text(doc, "wp:post_modified_gmt", ymdhms(modified_raw)))
        item.appendChild(make_text(doc, "wp:comment_status", "closed"))
        item.appendChild(make_text(doc, "wp:ping_status", "closed"))
        item.appendChild(make_text(doc, "wp:post_name", slug))
        item.appendChild(make_text(doc, "wp:status", status))
        item.appendChild(make_text(doc, "wp:post_parent", "0"))
        item.appendChild(make_text(doc, "wp:menu_order", "0"))
        item.appendChild(make_text(doc, "wp:post_type", "post"))
        item.appendChild(make_text(doc, "wp:post_password", ""))
        item.appendChild(make_text(doc, "wp:is_sticky", "0"))

        # Assign ONE category
        cat_el = doc.createElement("category")
        cat_el.setAttribute("domain", "category")
        cat_el.setAttribute("nicename", cat_slug)
        cat_el.appendChild(doc.createCDATASection(cat_name))
        item.appendChild(cat_el)

        # Assign tags (optional)
        for t in tag_list:
            t_el = doc.createElement("category")
            t_el.setAttribute("domain", "post_tag")
            t_el.setAttribute("nicename", slugify(t))
            t_el.appendChild(doc.createCDATASection(t))
            item.appendChild(t_el)

    return doc


def convert_file(json_path: Path, out_path: Path) -> Tuple[int, int, int]:
    items = json.loads(json_path.read_text(encoding="utf-8"))
    if not isinstance(items, list):
        raise ValueError(f"{json_path.name}: expected JSON array of posts")

    doc = build_wxr(items)
    out_path.write_bytes(doc.toprettyxml(indent="  ", encoding="utf-8"))

    post_count = len(items)
    cat_count = len({extract_category(r)[1] for r in items})
    tag_count = len({slugify(t) for r in items for t in extract_tags(r)})

    return post_count, cat_count, tag_count


def main() -> int:
    if not IN_DIR.exists():
        print(f"ERROR: Missing input folder: {IN_DIR.resolve()}", file=sys.stderr)
        return 1

    OUT_DIR.mkdir(parents=True, exist_ok=True)

    json_files = sorted(IN_DIR.glob("*.json"))
    if not json_files:
        print(f"ERROR: No JSON files found in: {IN_DIR.resolve()}", file=sys.stderr)
        return 1

    for jp in json_files:
        op = OUT_DIR / f"{jp.stem}.xml"
        posts, cats, tags = convert_file(jp, op)
        print(
            f"OK: {jp.name} -> {op.as_posix()} | posts={posts} categories={cats} tags={tags}"
        )

    # Helpful warning if you haven't completed the ID mapping yet
    if len(CATEGORY_ID_TO_NAME) <= 1:
        print(
            "\nNOTE: You only mapped category ID '25' -> 'Monthly Report'.\n"
            "If other JSON posts use other numeric category IDs, add them to CATEGORY_ID_TO_NAME.\n"
            "Otherwise they will import as 'Uncategorized'.\n",
            file=sys.stderr,
        )

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
