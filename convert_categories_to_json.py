import csv
import json
import os

def convert_tsv_to_json(input_file, output_file):
    if not os.path.exists(input_file):
        print(f"Error: File {input_file} not found.")
        return

    data = []
    with open(input_file, 'r', encoding='utf-8', newline='') as tsv_file:
        reader = csv.DictReader(tsv_file, delimiter='\t')
        for row in reader:
            data.append(row)

    with open(output_file, 'w', encoding='utf-8') as json_file:
        json.dump(data, json_file, indent=4)
    
    print(f"Successfully converted {input_file} to {output_file}")

if __name__ == "__main__":
    input_path = 'tsv-files/neuron_categories.tsv'
    output_path = 'categories.json'
    convert_tsv_to_json(input_path, output_path)
