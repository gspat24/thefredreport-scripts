#!/usr/bin/env python3
"""
add_product_id.py

Updates a CSV file in-place to add a 'PRODUCT ID' column.

The 'PRODUCT ID' is determined by looking up the 'PAYMENTPLAN TITLE' in a
statically defined MemberPress payment plans template.
"""

import argparse
import csv
import sys
from pathlib import Path

# Statically define the path to the template file
TEMPLATE_PATH = (
    Path(__file__).parent / "memberpress-template/memberpress-paymentplans-template.csv"
)


def get_product_id_lookup() -> dict:
    """
    Creates a lookup dictionary mapping PAYMENTPLAN_TITLE to PRODUCT_ID
    from the template file.
    """
    if not TEMPLATE_PATH.is_file():
        print(f"Error: Template file not found at {TEMPLATE_PATH}", file=sys.stderr)
        sys.exit(1)

    with open(TEMPLATE_PATH, mode="r", encoding="utf-8") as infile:
        reader = csv.DictReader(infile)
        # Ensure the required columns exist in the template
        if (
            "PAYMENTPLAN_TITLE" not in reader.fieldnames
            or "PRODUCT_ID" not in reader.fieldnames
        ):
            print(
                f"Error: Template file must contain 'PAYMENTPLAN_TITLE' and 'PRODUCT_ID' columns.",
                file=sys.stderr,
            )
            sys.exit(1)
        return {row["PAYMENTPLAN_TITLE"]: row["PRODUCT_ID"] for row in reader}


def main():
    """Main function to update the CSV file."""
    parser = argparse.ArgumentParser(
        description="Update a CSV file in-place by adding a 'PRODUCT ID' column."
    )
    parser.add_argument(
        "--input", required=True, help="Path to the CSV file to update."
    )
    args = parser.parse_args()

    input_file = Path(args.input)
    if not input_file.is_file():
        print(f"Error: Input file not found at {args.input}", file=sys.stderr)
        sys.exit(1)

    product_id_lookup = get_product_id_lookup()

    # Read the original data into memory
    try:
        with open(input_file, mode="r", encoding="utf-8") as infile:
            reader = csv.DictReader(infile)
            original_headers = reader.fieldnames
            if "PAYMENTPLAN TITLE" not in original_headers:
                print(
                    f"Error: Input file must contain a 'PAYMENTPLAN TITLE' column.",
                    file=sys.stderr,
                )
                sys.exit(1)

            data = list(reader)

        # Add the 'PRODUCT ID' to each row and remove unwanted keys
        for row in data:
            # Remove the unwanted 'None' key if it exists
            if None in row:
                del row[None]

            payment_title = row.get("PAYMENTPLAN TITLE")
            row["PRODUCT ID"] = product_id_lookup.get(payment_title, "")

        updated_headers = original_headers
        if "PRODUCT ID" not in updated_headers:
            updated_headers.append("PRODUCT ID")

        with open(
            input_file.with_name(input_file.stem + "_updated" + input_file.suffix),
            mode="w",
            encoding="utf-8",
            newline="",
        ) as outfile:
            writer = csv.DictWriter(outfile, fieldnames=updated_headers)
            writer.writeheader()
            writer.writerows(data)

        print(f"Successfully updated '{args.input}' with 'PRODUCT ID' column.")

    except Exception as e:
        print(f"An error occurred: {e}", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
