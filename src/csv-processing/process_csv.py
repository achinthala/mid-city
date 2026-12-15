originalSource = "midcity_product_import_raw(full).csv"
filterProductIds = bool(False)



import remove_csv_columns
import filter_products
import split_csv


remove_csv_columns.removeColumns(originalSource)

if (filterProductIds):
    filter_products.filterProducts()

split_csv.splitFile()
