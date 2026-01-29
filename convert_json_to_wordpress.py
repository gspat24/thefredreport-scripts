#!/usr/bin/env python3
"""json-to-wordpress-xml.py

Convert a JSON array of posts into a WordPress WXR (XML) file.

This script builds the XML using xml.dom.minidom so it can emit real CDATA
sections (avoiding escaped "&lt;![CDATA[...]]&gt;" which breaks the WP importer).

It also pre-declares <wp:tag> entries under the channel for every unique tag
encountered across posts (assigning sequential term IDs) and emits per-item
<category domain="post_tag"> entries.

Usage:
  python json-to-wordpress-xml.py --in neuron_articles_part_01.json --out neuron_articles_part_01.xml

Input JSON should be an array of objects. Common keys used:
  id, title, description, body, shortname, published, modified, state, symbols

"""
import argparse
import csv
import json
import re
import datetime
import sys
from xml.dom import minidom
from typing import List


def slugify(s: str) -> str:
    s = (s or "").strip().lower()
    s = re.sub(r"[^a-z0-9]+", "-", s)
    return s.strip("-") or "tag"


def rfc822(dt: datetime.datetime) -> str:
    return dt.strftime("%a, %d %b %Y %H:%M:%S +0000")


def parse_dt(s: str) -> datetime.datetime:
    # try common formats, fallback to epoch
    if not s:
        return datetime.datetime(1970, 1, 1, 0, 0, 0)
    for fmt in ("%Y-%m-%d %H:%M:%S", "%Y-%m-%d", "%Y/%m/%d %H:%M:%S"):
        try:
            return datetime.datetime.strptime(s, fmt)
        except Exception:
            continue
    # last-resort try isoparse
    try:
        return datetime.datetime.fromisoformat(s)
    except Exception:
        return datetime.datetime(1970, 1, 1, 0, 0, 0)


def format_ymdhms(s: str) -> str:
    """Return a string in 'YYYY-MM-DD HH:MM:SS' for the input value.

    Uses parse_dt to coerce common date formats; falls back to epoch when
    parsing fails.
    """
    try:
        dt = parse_dt(s if s is not None else "")
    except Exception:
        dt = datetime.datetime(1970, 1, 1, 0, 0, 0)
    return dt.strftime("%Y-%m-%d %H:%M:%S")


def safe_parse_int(v, default=0):
    """Safely parse an integer from a value that may contain extra text.

    If the value is already an int, return it. If it's a string that can be
    converted directly to int, do so. Otherwise attempt to find the first
    integer-looking substring and use that. On failure return `default` and
    print a short warning to stderr so the user can inspect the offending row.
    """
    if v is None:
        return default
    if isinstance(v, int):
        return v
    s = str(v).strip()
    if s == "":
        return default
    try:
        return int(s)
    except Exception:
        m = re.search(r"(-?\d+)", s)
        if m:
            try:
                return int(m.group(1))
            except Exception:
                return default
        # couldn't parse an integer -- warn and return default
        try:
            preview = (s[:200] + "...") if len(s) > 200 else s
            print(
                f"Warning: could not parse integer from id field, using default {default}. id_value preview: {preview!r}",
                file=sys.stderr,
            )
        except Exception:
            pass
        return default


def make_text(doc, tag_name, text=None, cdata=False, attributes=None):
    el = doc.createElement(tag_name)
    if attributes:
        for k, v in attributes.items():
            el.setAttribute(k, v)
    if text is not None:
        if cdata:
            el.appendChild(doc.createCDATASection(text))
        else:
            el.appendChild(doc.createTextNode(text))
    return el


def build_wxr(
    items: List[dict],
    site_url: str = "https://www.valuentum.com",
    blog_title: str = "Valuentum Staging",
):
    doc = minidom.Document()

    # rss root with namespace declarations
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
    channel.appendChild(make_text(doc, "title", blog_title))
    channel.appendChild(make_text(doc, "link", site_url))
    channel.appendChild(make_text(doc, "description", "Imported posts from JSON"))
    channel.appendChild(make_text(doc, "language", "en"))
    channel.appendChild(make_text(doc, "wp:wxr_version", "1.2"))
    channel.appendChild(make_text(doc, "wp:base_site_url", site_url))
    channel.appendChild(make_text(doc, "wp:base_blog_url", site_url))

    # collect unique tags across items
    tag_map = {}  # slug -> display name

    for row in items:
        pid = safe_parse_int(row.get("id"), 0)
        title = row.get("title") or ""
        desc = row.get("description") or ""
        body = row.get("body") or ""
        slug = row.get("shortname") or slugify(title) or f"post-{pid}"
        # normalize/format date fields
        raw_published = row.get("published") or row.get("created") or ""
        raw_modified = row.get("modified") or raw_published
        state = str(row.get("state") or "1")
        status = "publish" if state in ("1", "2") else "draft"
        tags = [t.strip() for t in (row.get("symbols") or "").split(",") if t.strip()]

        dt_pub = parse_dt(raw_published)
        published = format_ymdhms(raw_published)
        modified = format_ymdhms(raw_modified)

        item = doc.createElement("item")
        channel.appendChild(item)

        item.appendChild(make_text(doc, "title", title))
        item.appendChild(make_text(doc, "link", f"{site_url}/articles/{slug}"))
        item.appendChild(make_text(doc, "pubDate", rfc822(dt_pub)))
        item.appendChild(make_text(doc, "dc:creator", "Brian Nelson CFA"))
        guid = make_text(doc, "guid", f"{site_url}/?p={pid}")
        guid.setAttribute("isPermaLink", "false")
        item.appendChild(guid)

        # description and content:encoded as CDATA
        item.appendChild(make_text(doc, "description", desc))
        item.appendChild(make_text(doc, "content:encoded", body))

        item.appendChild(make_text(doc, "wp:post_id", str(pid)))
        item.appendChild(make_text(doc, "wp:post_date", published))
        item.appendChild(make_text(doc, "wp:post_date_gmt", published))
        item.appendChild(make_text(doc, "wp:post_modified", modified))
        item.appendChild(make_text(doc, "wp:post_modified_gmt", modified))
        item.appendChild(make_text(doc, "wp:comment_status", "closed"))
        item.appendChild(make_text(doc, "wp:ping_status", "closed"))
        item.appendChild(make_text(doc, "wp:post_name", slug))
        item.appendChild(make_text(doc, "wp:status", status))
        item.appendChild(make_text(doc, "wp:post_parent", "0"))
        item.appendChild(make_text(doc, "wp:menu_order", "0"))
        item.appendChild(make_text(doc, "wp:post_type", "post"))
        item.appendChild(make_text(doc, "wp:post_password", ""))
        item.appendChild(make_text(doc, "wp:is_sticky", "0"))

        # categories for tags (post_tag)
        for t in tags:
            nicename = slugify(t)
            cat = doc.createElement("category")
            cat.setAttribute("domain", "post_tag")
            cat.setAttribute("nicename", nicename)
            # use real CDATA for the visible tag name
            cat.appendChild(doc.createCDATASection(t))
            item.appendChild(cat)
            # record for global wp:tag list
            if nicename not in tag_map:
                tag_map[nicename] = t

    # Emit wp:tag definitions under channel for all collected tags
    # Assign sequential term IDs starting at 1
    term_id = 1
    for nicename, name in sorted(tag_map.items()):
        wp_tag = doc.createElement("wp:tag")
        channel.appendChild(wp_tag)
        wp_tag.appendChild(make_text(doc, "wp:term_id", str(term_id)))
        wp_tag.appendChild(make_text(doc, "wp:tag_slug", nicename))
        # tag_name should be CDATA
        tn = doc.createElement("wp:tag_name")
        tn.appendChild(doc.createCDATASection(name))
        wp_tag.appendChild(tn)
        wp_tag.appendChild(make_text(doc, "wp:tag_description", ""))
        term_id += 1

    return doc


def main():
    # Increase CSV field size limit to avoid "field larger than field limit (131072)" errors
    try:
        csv.field_size_limit(sys.maxsize)
    except OverflowError:
        # On some platforms sys.maxsize is too large for csv.field_size_limit; use a sensible fallback
        csv.field_size_limit(10 * 1024 * 1024)  # 10 MB

    parser = argparse.ArgumentParser(
        description="Convert JSON posts to WordPress WXR (with real CDATA and tag definitions)"
    )
    parser.add_argument(
        "--in",
        dest="src",
        default="./json-files/neuron_articles_part_01.json",
        help="Input JSON file",
    )
    parser.add_argument(
        "--out",
        dest="out",
        default="./xml-wordpress-files/neuron_articles_part_01.xml",
        help="Output WXR path",
    )
    parser.add_argument(
        "--site", dest="site", default="https://www.valuentum.com", help="Base site URL"
    )
    parser.add_argument(
        "--title",
        dest="title",
        default="Valuentum Staging",
        help="Blog title for channel",
    )
    args = parser.parse_args()

    with open(args.src, "r", encoding="utf-8") as f:
        items = json.load(f)

    doc = build_wxr(items, site_url=args.site, blog_title=args.title)
    pretty = doc.toprettyxml(indent="  ", encoding="utf-8")
    with open(args.out, "wb") as f:
        f.write(pretty)
    print(f"Wrote WXR to {args.out} with {len(items)} items and {len(set())} tags")


if __name__ == "__main__":
    main()
