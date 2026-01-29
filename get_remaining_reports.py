import os
import json


special_reports = [
    "The Fred Report - Special Research - Comprehensive Life Settlement Solutions",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 05/07/20",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 03/14/19",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 03/27/18",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 06/01/17",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 12/27/16",
    "The Fred Report - Special Research - Currency Report July 2016",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 03/04/16",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 12/21/15",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 07/14/15",
    "The Fred Report - Special Research - Long Term Capital Gains",
    "Research Piece: Understanding ETF Liquidity with Invesco PowerShares&#039; Grayson Lipton",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 07/25/14",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 01/13/14",
    "The Fred Report - Special Research - Tax Loss Bounce Review",
    "Research Piece: Good Morning Wall St. - VIX &quot;Camelot Phase&quot;",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE 01/22/13",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks - UPDATE",
    "The Fred Report - Special Research - Small-Cap Sectors and Stocks",
    "The Fred Report - Special Research - Currency Report",
    "Research Piece: Using % Bears Condition Indicator",
    "Research Piece: Stock Selection – A Test of Relative Stock Values Reported Over 17-1/2 Years",
    "Research Piece: Technical Perspectives – Louise Yamada",
    "Research Piece: Seasonal Look at Agricultural Commodities",
    "Research Piece: Secular Bear May Be Bull",
    "Research Piece: Ides of September and October",
    "Research Piece: Gaps Defined",
    "Research Piece: Gaps",
    "Research Piece: Investor&#039;s Intelligence Bears - Follow Up",
    "Research Piece: Using Relative Price Trend – by Bob Robbins",
    "Research Piece: Moving Averages",
    "Research Piece: January Effect and Small Cap Stocks",
    "Research Piece: Investor&#039;s Intelligence Bears",
]


def get_remaining_reports():
    reports_data = []
    remaining_reports_preview = []
    json_dir = "json_articles"

    if not os.path.isdir(json_dir):
        print(f"Warning: Directory not found '{json_dir}'")
        return reports_data, remaining_reports_preview

    for filename in os.listdir(json_dir):
        if filename.endswith(".json") and filename != "articles_10.json":
            file_path = os.path.join(json_dir, filename)
            try:
                with open(file_path, "r") as f:
                    articles = json.load(f)
                    for data in articles:
                        title = data.get("title")
                        if title and title.strip() not in special_reports:
                            remaining_reports_preview.append(
                                {
                                    "title": title.strip(),
                                    "published": data.get("published"),
                                }
                            )
                            reports_data.append(data)
            except json.JSONDecodeError:
                print(f"Warning: Could not decode JSON for '{filename}'")
            except Exception as e:
                print(f"An error occurred with file {filename}: {e}")

    # Sort reports by published date, from latest to oldest
    reports_data.sort(key=lambda x: x.get("published", ""), reverse=False)
    remaining_reports_preview.sort(key=lambda x: x.get("published", ""), reverse=False)

    return reports_data, remaining_reports_preview


reports_data, remaining_reports_preview = get_remaining_reports()

output_path = os.path.join("json_articles/remaining_reports", "remaining_reports.json")

try:
    os.makedirs(os.path.dirname(output_path), exist_ok=True)

    chunk_size = 300
    for i, chunk in enumerate(
        [
            reports_data[j : j + chunk_size]
            for j in range(0, len(reports_data), chunk_size)
        ]
    ):
        chunk_path = os.path.join(
            "json_articles/remaining_reports", f"remaining_reports_{i}.json"
        )
        with open(chunk_path, "w") as f:
            json.dump(chunk, f, indent=4)
        print(f"Successfully saved chunk {i} ({len(chunk)} reports) to '{chunk_path}'")
    print(f"Successfully saved remaining reports to '{output_path}'")
except Exception as e:
    print(f"Error saving remaining reports to '{output_path}': {e}")

print(f"\nFound {len(remaining_reports_preview)} remaining reports.")
