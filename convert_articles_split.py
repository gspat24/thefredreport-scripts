import csv
import os
import sys

# Increase the field size limit
max_int = sys.maxsize
while True:
    # decrease the maxInt value by factor 10
    # as long as the OverflowError occurs.
    try:
        csv.field_size_limit(max_int)
        break
    except OverflowError:
        max_int = int(max_int / 10)


def split_tsv_to_csv(input_file, output_dir, chunk_size=300):
    if not os.path.exists(input_file):
        print(f"Error: File {input_file} not found.")
        return

    if not os.path.exists(output_dir):
        os.makedirs(output_dir)

    with open(input_file, "r", encoding="utf-8", newline="") as tsv_file:
        reader = csv.DictReader(tsv_file, delimiter="\t")
        fieldnames = reader.fieldnames

        chunk = []
        file_count = 1

        for row in reader:
            chunk.append(row)

            if len(chunk) == chunk_size:
                output_file = os.path.join(output_dir, f"articles_{file_count}.csv")
                write_chunk(output_file, fieldnames, chunk)
                print(f"Created {output_file}")
                chunk = []
                file_count += 1

        # Write remaining records
        if chunk:
            output_file = os.path.join(output_dir, f"articles_{file_count}.csv")
            write_chunk(output_file, fieldnames, chunk)
            print(f"Created {output_file}")


def write_chunk(filename, fieldnames, data):
    with open(filename, "w", encoding="utf-8", newline="") as csv_file:
        writer = csv.DictWriter(csv_file, fieldnames=fieldnames)
        writer.writeheader()
        writer.writerows(data)


if __name__ == "__main__":
    input_path = "tsv-files/neuron_articles.tsv"
    output_directory = "split_articles"
    split_tsv_to_csv(input_path, output_directory)
