import csv
import json

# imported:

importedCustomerIds = ["2158", "12419", "2835"]
allowedCustomerIds = []

with open("product-group-export-full-1-3.csv", "r", encoding='utf-8-sig') as csvfile:
    reader = csv.reader(csvfile)
    header = next(reader)
    print(header)
    customerIdIndex = header.index("Customer ID")
    exportData = {}

    for row in reader:
        customerId = row[customerIdIndex]

        if len(allowedCustomerIds) and customerId not in allowedCustomerIds:
            continue

        if customerId in importedCustomerIds:
            continue

        if customerId not in exportData:
            exportData[customerId] = {}

        category = row[1]
        groupName = row[2]
        if not groupName:
            groupName = category
            category = ""
        
        groupKey = category + "__" + groupName

        print(groupKey)
        product = {}
        product["productId"] = row[3]
        product["qty"] = row[4]
        product["description"] = row[5]

        if groupKey in exportData[customerId]:
            exportData[customerId][groupKey]["products"].append(product)
        else:
            pg = {}
            pg["name"] = groupName
            pg["category"] = category
            pg["products"] = [product]
            exportData[customerId][groupKey] = pg


with open("product_groups.json", "w") as jsonfile:
    json.dump(exportData, jsonfile, indent=4)
