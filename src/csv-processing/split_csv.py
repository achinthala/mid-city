
def splitFile(src = "midcity_product_import_full.csv"):

    chunk_size = 180
    filepath = "csv_import"
    filename = src


    def write_chunk(part, lines):
        with open(f"./{filepath}/tmp/full-product-import-{part}.csv", "w") as data_file:
            data_file.write(header)
            data_file.writelines(lines)


    with open(f"./{filepath}/{filename}", "r") as f:
        count = 0
        header = f.readline()
        lines = []
        for line in f:
            count += 1
            lines.append(line)
            if count % chunk_size == 0:
                write_chunk(count // chunk_size, lines)
                lines = []

        # write remainder
        if len(lines) > 0:
            write_chunk(count // chunk_size, lines)
