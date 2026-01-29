#!/usr/bin/env python3
"""
update_subscription_details.py

Updates a CSV file in-place to add subscription-related columns:
- PERIOD
- PERIOD TYPE
- PAYMENT METHOD
- STATUS
"""

import argparse
import csv
import sys
from pathlib import Path

# Statically define the path to the payment plans template file
PLANS_TEMPLATE_PATH = (
    Path(__file__).parent
    / "subhub-website-exported-files/subhub-website-exported-payment-plans.csv"
)


def get_payment_plan_details_lookup() -> dict:
    """
    Creates a lookup dictionary from the payment plans template.
    Maps the plan 'id' to its frequency and multiplier.
    """
    if not PLANS_TEMPLATE_PATH.is_file():
        print(
            f"Error: Plans template file not found at {PLANS_TEMPLATE_PATH}",
            file=sys.stderr,
        )
        sys.exit(1)

    lookup = {}
    with open(PLANS_TEMPLATE_PATH, mode="r", encoding="utf-8") as infile:
        reader = csv.DictReader(infile)
        required_cols = ["id", "frequency", "multiplier"]
        if not all(col in reader.fieldnames for col in required_cols):
            print(
                f"Error: Plans template must contain {', '.join(required_cols)} columns.",
                file=sys.stderr,
            )
            sys.exit(1)

        for row in reader:
            lookup[row["id"]] = {
                "frequency": row["frequency"],
                "multiplier": row["multiplier"],
            }
    return lookup


def main():
    """Main function to update the CSV file."""
    parser = argparse.ArgumentParser(
        description="Update a CSV file by adding subscription detail columns."
    )
    parser.add_argument(
        "--input", required=True, help="Path to the CSV file to update."
    )
    args = parser.parse_args()

    input_file = Path(args.input)
    if not input_file.is_file():
        print(f"Error: Input file not found at {args.input}", file=sys.stderr)
        sys.exit(1)

    plan_details_lookup = get_payment_plan_details_lookup()

    try:
        # Read the original data into memory
        with open(input_file, mode="r", encoding="utf-8") as infile:
            reader = csv.DictReader(infile)
            original_headers = reader.fieldnames
            required_input_cols = [
                "STRIPE SUBSCRIPTION ID",
                "SUBSTATUS",
                "PAYMENTPLAN CODE",
            ]
            if not all(col in original_headers for col in required_input_cols):
                print(
                    f"Error: Input file must contain {', '.join(required_input_cols)} columns.",
                    file=sys.stderr,
                )
                sys.exit(1)

            data = list(reader)

        # Define the new columns to be added
        new_columns = ["PERIOD", "PERIOD TYPE", "PAYMENT METHOD", "STATUS"]

        # Process each row to add the new data
        for row in data:
            # 1. Set PAYMENT METHOD
            row["PAYMENT METHOD"] = (
                "stripe" if row.get("STRIPE SUBSCRIPTION ID") else "manual"
            )

            # 2. Set STATUS
            row["STATUS"] = (
                "complete" if row.get("SUBSTATUS") == "ONGOING" else "pending"
            )

            # 3. Set PERIOD and PERIOD TYPE from lookup
            plan_code = row.get("PAYMENTPLAN CODE")
            plan_details = plan_details_lookup.get(plan_code, {})

            frequency = plan_details.get("frequency", "")
            if frequency.lower() == "monthly":
                row["PERIOD TYPE"] = "months"
            elif frequency.lower() == "annually":
                row["PERIOD TYPE"] = "years"
            else:
                row["PERIOD TYPE"] = ""

            row["PERIOD"] = plan_details.get("multiplier", "")

        # Write the updated data back to the same file
        updated_headers = original_headers + [
            col for col in new_columns if col not in original_headers
        ]

        with open(
            input_file.with_name(input_file.stem + "_updated" + input_file.suffix),
            mode="w",
            encoding="utf-8",
            newline="",
        ) as outfile:
            writer = csv.DictWriter(outfile, fieldnames=updated_headers)
            writer.writeheader()
            writer.writerows(data)

        print(f"Successfully updated '{args.input}' with subscription details.")

    except Exception as e:
        print(f"An error occurred: {e}", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
