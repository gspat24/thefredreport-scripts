import csv

# The list of row numbers from the import error report
ERROR_ROWS = [
    19,
    474,
    494,
    554,
    585,
    705,
    715,
    736,
    740,
    741,
    765,
    767,
    771,
    778,
    808,
    837,
    849,
    853,
    876,
    880,
    884,
    893,
    978,
    1002,
    1117,
    1157,
    1179,
    1188,
    1211,
    1218,
    1219,
    1236,
    1241,
    1242,
    1307,
    1308,
    1314,
    1369,
    1370,
    1441,
    1451,
    1468,
    1469,
    1559,
    1572,
    1780,
    1839,
    1849,
    1850,
    1852,
    1854,
    1883,
    1911,
    1912,
    1917,
    1944,
    1997,
    2004,
    2010,
    2011,
    2079,
    2083,
    2087,
    2100,
    2164,
    2181,
    2231,
    2241,
    2245,
    2254,
    2261,
    2262,
    2263,
    2264,
    2265,
    2270,
    2271,
    2272,
    2273,
    2274,
    2276,
    2277,
    2278,
    2281,
    2282,
    2283,
    2284,
    2285,
    2286,
    2287,
    2288,
    2292,
    2294,
    2295,
    2298,
    2299,
    2304,
    2305,
    2306,
    2307,
    2309,
    2310,
    2311,
    2313,
    2314,
    2315,
    2316,
    2317,
    2318,
    2319,
    2320,
    2321,
    2322,
    2323,
    2324,
    2325,
    2326,
    2328,
    2329,
    2330,
    2331,
    2332,
    2333,
    2334,
    2335,
    2336,
    2350,
    2351,
    2352,
    2359,
    2416,
    2437,
    2554,
    2562,
    2651,
]

# Path to the CSV file
CSV_FILE_PATH = "subhub-website-exported-files/subhub-website-exported-users.csv"
OUTPUT_CSV_PATH = "payment_titles_of_error_rows.csv"


def get_payment_titles_for_rows(file_path, row_numbers, output_path):
    """
    Reads a CSV file and writes the 'PAYMENTPLAN TITLE' for specified row numbers
    to an output CSV file.

    Args:
        file_path (str): The path to the input CSV file.
        row_numbers (list): A list of 1-based row numbers to retrieve data from.
        output_path (str): The path to the output CSV file.
    """
    try:
        with open(file_path, mode="r", encoding="utf-8") as infile, open(
            output_path, mode="w", newline="", encoding="utf-8"
        ) as outfile:
            reader = csv.DictReader(infile)
            writer = csv.writer(outfile)

            # Write header to the output file
            writer.writerow(
                [
                    "ROW ID ERROR",
                    "PAYMENTPLAN TITLE",
                    "STRIPE SUBSCRIPTION",
                    "EMAIL",
                    "FIRSTNAME",
                    "LASTNAME",
                ]
            )

            # Create a set for faster lookups
            rows_to_find = set(row_numbers)

            print(f"Reading from: {file_path}")
            print(f"Writing to: {output_path}")

            # Enumerate rows, starting from 2 to account for the header row (1-based index)
            for i, row in enumerate(reader, start=2):
                if i in rows_to_find:
                    payment_title = row.get("PAYMENTPLAN TITLE", "N/A")
                    stripe_subscription = row.get("STRIPE SUBSCRIPTION", "N/A")
                    email = row.get("EMAIL", "N/A")
                    first_name = row.get("FIRST NAME", "N/A")
                    last_name = row.get("LAST NAME", "N/A")
                    writer.writerow(
                        [
                            i,
                            payment_title,
                            stripe_subscription,
                            email,
                            first_name,
                            last_name,
                        ]
                    )

            print("Successfully exported the data to CSV.")

    except FileNotFoundError:
        print(f"Error: File not found at {file_path}")
    except Exception as e:
        print(f"An error occurred: {e}")


if __name__ == "__main__":
    get_payment_titles_for_rows(CSV_FILE_PATH, ERROR_ROWS, OUTPUT_CSV_PATH)
