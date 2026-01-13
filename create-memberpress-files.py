#!/usr/bin/env python3
"""
create-memberpress-files.py

Convert a SubHub exported users CSV into 3 MemberPress import CSVs:
- users.csv
- subscriptions.csv
- transactions.csv
"""

import argparse
import csv
import os
from datetime import datetime

TEMPLATE_COLUMNS = {
    "users": [
        "username",
        "email",
        "first_name",
        "last_name",
        "role",
        "phone_number",
        "billing_address_1",
        "billing_address_2",
        "billing_city",
        "billing_state",
        "billing_postcode",
        "billing_country",
    ],
    "subscriptions": [
        "username",
        "product_id",
        "amount",
        "total",
        "sub_num",
        "payment_method",
        "period",
        "period_type",
        "status",
        "created_at",
        "expires_at",
    ],
    "transactions": [
        "username",
        "product_id",
        "amount",
        "total",
        "sub_num",
        "payment_method",
        "send_welcome",
        "trans_num",
        "status",
        "created_at",
        "expires_at",
    ],
}


def format_date(date_str: str) -> str:
    """Converts a date string from 'DD Mon YYYY' to 'YYYY-MM-DD HH:MM:SS' format."""
    if not date_str:
        return ""
    try:
        # Assuming the input format is like '12 Dec 2025'
        dt = datetime.strptime(date_str, "%d %b %Y")
        return dt.strftime("%Y-%m-%d %H:%M:%S")
    except ValueError:
        # If parsing fails, return the original string or an empty one
        return date_str


def generate_import_files(input_path: str, outdir: str):
    """
    Reads the input CSV and generates all three MemberPress CSV files
    with the specified logic.
    """
    os.makedirs(outdir, exist_ok=True)

    users_output_path = os.path.join(outdir, "memberpress-users.csv")
    subs_output_path = os.path.join(outdir, "memberpress-subscriptions.csv")
    trans_output_path = os.path.join(outdir, "memberpress-transactions.csv")

    try:
        with open(input_path, mode="r", encoding="utf-8") as infile:
            reader = csv.DictReader(infile)
            data = list(reader)
    except FileNotFoundError:
        print(f"Error: Input file not found at {input_path}")
        return

    with open(users_output_path, "w", newline="") as users_file, open(
        subs_output_path, "w", newline=""
    ) as subs_file, open(trans_output_path, "w", newline="") as trans_file:

        users_writer = csv.DictWriter(users_file, fieldnames=TEMPLATE_COLUMNS["users"])
        subs_writer = csv.DictWriter(
            subs_file, fieldnames=TEMPLATE_COLUMNS["subscriptions"]
        )
        trans_writer = csv.DictWriter(
            trans_file, fieldnames=TEMPLATE_COLUMNS["transactions"]
        )

        users_writer.writeheader()
        subs_writer.writeheader()
        trans_writer.writeheader()

        for row in data:
            userid = row.get("USERID", "")

            # --- User Row ---
            users_writer.writerow(
                {
                    "username": userid,
                    "email": row.get("EMAIL"),
                    "first_name": row.get("FIRST NAME"),
                    "last_name": row.get("LAST NAME"),
                    "role": "subscriber",
                    "phone_number": row.get("PHONE"),
                    "billing_address_1": row.get("ADDRESS1"),
                    "billing_address_2": row.get("ADDRESS2"),
                    "billing_city": row.get("CITY"),
                    "billing_state": row.get("STATE"),
                    "billing_postcode": row.get("POSTCODE"),
                    "billing_country": row.get("COUNTRY"),
                }
            )

            # --- Subscription Row ---
            sub_num = row.get("STRIPE SUBSCRIPTION ID") or f"sub_{userid}"
            sub_trans_common_row_data = {
                "username": userid,
                "product_id": row.get("PRODUCT ID"),
                "amount": row.get("PAYMENTPLAN AMOUNT"),
                "total": row.get("PAYMENTPLAN AMOUNT"),
                "sub_num": sub_num,
                "created_at": format_date(row.get("CREATED")),
                "expires_at": format_date(row.get("EXPIRES")),
                # Default other fields to empty if not specified
                "payment_method": row.get("PAYMENT METHOD"),
                "status": row.get("STATUS"),
            }
            subscription_row_data = {
                **sub_trans_common_row_data,
                "period": row.get("PERIOD"),
                "period_type": row.get("PERIOD TYPE"),
            }
            subs_writer.writerow(subscription_row_data)

            # --- Transaction Row ---
            trans_num = f"trans_{userid}"
            transaction_row_data = {
                **sub_trans_common_row_data,
                "send_welcome": 0,
                "trans_num": trans_num,
            }
            trans_writer.writerow(transaction_row_data)

    print(f"Successfully created files in {outdir}")


def main():
    parser = argparse.ArgumentParser(
        description="Generate MemberPress import files from a SubHub export."
    )
    parser.add_argument("--input", required=True, help="Path to the input CSV file.")
    parser.add_argument(
        "--outdir",
        default="./memberpress-to-be-import",
        help="Directory for output files.",
    )
    args = parser.parse_args()

    generate_import_files(args.input, args.outdir)


if __name__ == "__main__":
    main()
