import json
import os
import re
from datetime import datetime


def format_media_title(title):
    """
    Formats the media title based on the article title.
    """
    title_lower = title.lower()

    # Default prefix and extension
    media_url_prefix = "/wp-content/uploads/2026/01/"

    # Conference Call
    if "conference call" in title_lower:
        match = re.search(r"(\w+)\s(\d{1,2}),\s(\d{4})", title)
        if match:
            month_str, day, year = match.groups()
            try:
                date_obj = datetime.strptime(f"{month_str} {day} {year}", "%B %d %Y")
                date_formatted = date_obj.strftime("%m%d%y")
                media_title = f"FredReport-Conference-Call-{date_formatted}.mp3"
                return f"{media_url_prefix}{media_title}"
            except ValueError:
                pass  # Fallback to default if date parsing fails

    # Monthly Review
    elif "monthly" in title_lower and "sector review" not in title_lower:
        match = re.search(r"(\w+)\s(\d{4})", title)
        if match:
            month, year = match.groups()
            media_title = f"The-Fred-Report-Monthly-Review-{year}-{month}.pdf"
            return f"{media_url_prefix}{media_title}"

    # Monthly Sector Review
    elif "sector review" in title_lower:
        match = re.search(r"(\w+)\s(\d{4})", title)
        if match:
            month, year = match.groups()
            media_title = f"The-Fred-Report-Monthly-Sector-Review-{year}-{month}.pdf"
            return f"{media_url_prefix}{media_title}"

    # Weekly Report
    elif "weekly" in title_lower:
        match = re.search(r"(\w+)\s(\d{1,2}),\s(\d{4})", title)
        if match:
            month_str, day, year = match.groups()
            try:
                date_obj = datetime.strptime(f"{month_str} {day} {year}", "%B %d %Y")
                date_formatted = date_obj.strftime("%m%d%Y")
                media_title = f"The-Fred-Report-Weekly-Report-{date_formatted}.pdf"
                return f"{media_url_prefix}{media_title}"
            except ValueError:
                pass

    # Mid Week Update
    elif "mid week update" in title_lower:
        match = re.search(r"(\w+)\s(\d{1,2}),\s(\d{4})", title)
        if match:
            month_str, day, year = match.groups()
            try:
                date_obj = datetime.strptime(f"{month_str} {day} {year}", "%B %d %Y")
                date_formatted = date_obj.strftime("%m%d%Y")
                media_title = f"The-Fred-Report-Mid-Week-Update-{date_formatted}.pdf"
                return f"{media_url_prefix}{media_title}"
            except ValueError:
                pass

    # Fallback for titles that don't match any specific rule
    # Generic slugification: replace non-alphanumeric with hyphen
    slug = re.sub(r"\s+", "-", title).lower()
    slug = re.sub(r"[^a-z0-9-]", "", slug)
    return f"{media_url_prefix}{slug}.pdf"


def process_json_files(directory):
    """
    Processes all JSON files in a directory to add the media_url field.
    """
    for filename in os.listdir(directory):
        if filename.endswith(".json"):
            filepath = os.path.join(directory, filename)

            try:
                with open(filepath, "r", encoding="utf-8") as f:
                    articles = json.load(f)
            except (json.JSONDecodeError, FileNotFoundError) as e:
                print(f"Could not read or parse {filepath}: {e}")
                continue

            updated_articles = []
            for article in articles:
                if "title" in article:
                    media_url = format_media_title(article["title"])
                    article["media_url"] = media_url

                    if "body" in article and article["body"]:
                        if media_url.endswith(".mp3"):
                            # For MP3s, replace src attributes in audio tags
                            pattern = r"src=&quot;\/downloads\/[^&]*&quot;"
                            replacement = f"src=&quot;{media_url}&quot;"
                            article["body"] = re.sub(
                                pattern, replacement, article["body"]
                            )
                        elif media_url.endswith(".pdf"):
                            # For PDFs, replace href attributes in anchor tags
                            pattern = r"href=&quot;\/downloads\/[^&]*&quot;"
                            replacement = f"href=&quot;{media_url}&quot;"
                            article["body"] = re.sub(
                                pattern, replacement, article["body"]
                            )

                updated_articles.append(article)

            try:
                with open(filepath, "w", encoding="utf-8") as f:
                    json.dump(updated_articles, f, indent=4)
                print(f"Successfully updated {filepath}")
            except IOError as e:
                print(f"Could not write to {filepath}: {e}")


if __name__ == "__main__":
    JSON_DIR = "json_articles"
    process_json_files(JSON_DIR)
