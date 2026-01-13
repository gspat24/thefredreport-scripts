import csv
import os

def process_members():
    input_file = 'neuron_members.tsv'
    plans_file = 'neuron_paymentplans.tsv'
    prices_file = 'paymentplans.csv'
    output_file = 'members.csv'

    # Check if input file exists
    if not os.path.exists(input_file):
        print(f"Error: {input_file} not found.")
        return

    plans = {}
    if os.path.exists(plans_file):
        with open(plans_file, mode='r', encoding='utf-8', newline='') as f:
            reader = csv.DictReader(f, delimiter='\t')
            for row in reader:
                plans[row['id']] = row['title']

    prices = {}
    if os.path.exists(prices_file):
        with open(prices_file, mode='r', encoding='utf-8', newline='') as f:
            reader = csv.DictReader(f)
            for row in reader:
                prices[row['name']] = row['price']

    with open(input_file, mode='r', encoding='utf-8', newline='') as tsvfile, \
         open(output_file, mode='w', encoding='utf-8', newline='') as csvfile:
        
        reader = csv.DictReader(tsvfile, delimiter='\t')
        
        fieldnames = [
            'ID', 'username', 'name', 'first_name', 'last_name', 'email', 
            'company', 'address', 'address2', 'city', 'postcode', 
            'country', 'phonenumber', 'paymentplan', 'paymentplan_name', 'price', 'create_at'
        ]
        
        writer = csv.DictWriter(csvfile, fieldnames=fieldnames)
        writer.writeheader()
        
        for row in reader:
            email = row.get('email', '').strip()
            if not email:
                continue

            # Construct the 'name' field (title + name)
            title = row.get('title', '').strip()
            original_name = row.get('name', '').strip()
            
            if title:
                full_name = f"{title} {original_name}"
            else:
                full_name = original_name
            
            payment_plan_id = row.get('paymentplan')
            payment_plan_name = plans.get(payment_plan_id)
            if not payment_plan_name:
                payment_plan_name = "30 Day Free Trial"

            price = prices.get(payment_plan_name, '')

            # Map fields
            output_row = {
                'ID': row.get('id'),
                'username': row.get('username'),
                'name': full_name,
                'first_name': row.get('name_first'),
                'last_name': row.get('name_last'),
                'email': email,
                'company': row.get('company'),
                'address': row.get('address1'),
                'address2': row.get('address2'),
                'city': row.get('city'),
                'postcode': row.get('postcode'),
                'country': row.get('country'),
                'phonenumber': row.get('phonenumber'),
                'paymentplan': payment_plan_id,
                'paymentplan_name': payment_plan_name,
                'price': price,
                'create_at': row.get('created')
            }
            
            writer.writerow(output_row)

    print(f"Successfully converted {input_file} to {output_file}")

if __name__ == "__main__":
    process_members()
