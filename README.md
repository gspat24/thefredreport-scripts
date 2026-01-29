
## Creating MemberPress Import Files

This section outlines the process for generating the CSV files required for importing users, subscriptions, and transactions into MemberPress from a SubHub export.

### Step-by-Step Instructions

1.  **Add Product ID to User Data**

    Run the `add_product_id.py` script to add the MemberPress product ID to the user export file.

    ```bash
    python add_product_id.py --input ./subhub-website-exported-files/subhub-website-exported-users.csv
    ```

2.  **Convert Subscription Details**

    Next, run the `update_subscription_details.py` script to convert the SubHub subscription data into the format required by MemberPress.

    ```bash
    python update_subscription_details.py --input ./subhub-website-exported-files/subhub-website-exported-users.csv
    ```

3.  **Manual File Update (Crucial Step)**

    After running the previous script, a new file named `subhub-website-exported-users-updated.csv` will be created. You **must** manually copy the contents of this updated file and paste them into the original `subhub-website-exported-users.csv` file.

    **This copy-paste action must be performed before proceeding to the next step.**

4.  **Generate Final MemberPress Import Files**

    Finally, run the `create-memberpress-files.py` script to generate the separate CSV files for users, subscriptions, and transactions.

    ```bash
    python create-memberpress-files.py --input ./subhub-website-exported-files/subhub-website-exported-users.csv
    ```

    This will create the following files inside the `./memberpress-to-be-import/` directory:
    *   `memberpress-users.csv`
    *   `memberpress-subscriptions.csv`
    *   `memberpress-transactions.csv`

5.  **Import into MemberPress**

    You can now import these files into your MemberPress site. Follow this specific order for importing:
    1.  Users
    2.  Subscriptions
    3.  Transactions
