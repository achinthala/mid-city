import json
import csv
import os

def filterProducts(src = "midcity_product_import_full.csv"):
    # Load JSON file
    with open("csv_import/product-ids.json") as f:
        data = json.load(f)

    # set product IDs variable
    product_ids = data["products"]

    # filter csv file
    filepath = "csv_import"
    filename = src

    # open export file
    with open(f"./{filepath}/{filename}", "r") as source:
        reader = csv.reader(source)
        header = next(reader)
        prod_id_index = header.index("PROD_ID")

        with open(f"./{filepath}/midcity_product_import-filtered.csv", "w") as result:
            writer = csv.writer(result)
            writer.writerow(header)

            for row in reader:
                if row[prod_id_index] in product_ids:
                    writer.writerow(row)

    os.remove(f"./{filepath}/{filename}")
    os.rename(f"./{filepath}/midcity_product_import-filtered.csv", f"./{filepath}/{filename}")
