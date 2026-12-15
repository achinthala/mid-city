import csv

def removeColumns(src = "midcity_product_import_raw.csv"):
    filepath = "csv_import"
    filename = src
    columnsFilename = "midcity_product_import_columns.csv"

    # open target columns file and get list of allowed columns
    targetFile = open(f"./{filepath}/{columnsFilename}", "r")
    reader = csv.reader(targetFile)
    columns = next(reader)

    # override list for testing
    columns = columns + [ 'APP_DOC', 'GENERIC_MFR_CATALOG_DOC', 'ADDITIONAL_SPECIFICATION_SHEET', 'OTHER_DOCUMENT_1', 'OTHER_DOCUMENT_2', 'OTHER_DOCUMENT_3', 'UNILOG_APPLICATION', 'UNILOG_WARRANTY', 'UNILOG_UNSPSC', 'UNILOG_ALTERNATE_PART_NUMBER_1', 'UNILOG_ALTERNATE_PART_NUMBER_2', 'DELTA_MC_HEADER' ]

    # open raw file (full export)
    with open(f"./{filepath}/{filename}", "r") as source:
        reader = csv.reader(source)
        header = next(reader)
        cols_to_remove = []

        # Find indexes to remove
        col_count = 0
        for col in header:
            if col not in columns:
                cols_to_remove.append(col_count)
            col_count += 1

        # remove from end first
        cols_to_remove = sorted(cols_to_remove, reverse=True)

        with open(f"./{filepath}/midcity_product_import_full.csv", "w") as result:
            writer = csv.writer(result)


            for col_index in cols_to_remove:
                del header[col_index]
            writer.writerow(header)

            for row in reader:
                for col_index in cols_to_remove:
                    del row[col_index]
                writer.writerow(row)
