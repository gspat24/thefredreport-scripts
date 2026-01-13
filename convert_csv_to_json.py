import csv
import json
import os

def convert_csv_to_json(input_dir, output_dir):
    if not os.path.exists(input_dir):
        print(f"Error: Directory {input_dir} not found.")
        return

    if not os.path.exists(output_dir):
        os.makedirs(output_dir)

    for filename in os.listdir(input_dir):
        if filename.endswith('.csv'):
            csv_path = os.path.join(input_dir, filename)
            json_filename = os.path.splitext(filename)[0] + '.json'
            json_path = os.path.join(output_dir, json_filename)
            
            data = []
            with open(csv_path, 'r', encoding='utf-8') as csv_file:
                reader = csv.DictReader(csv_file)
                for row in reader:
                    data.append(row)
            
            with open(json_path, 'w', encoding='utf-8') as json_file:
                json.dump(data, json_file, indent=4)
            
            print(f"Converted {filename} to {json_filename}")

if __name__ == "__main__":
    input_directory = 'split_articles'
    output_directory = 'json_articles'
    convert_csv_to_json(input_directory, output_directory)
