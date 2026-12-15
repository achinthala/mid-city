import csv
import re

# filter csv file
filepath = "csv_import"
filename = "web-users.csv"

# open export file
with open(f"./{filepath}/{filename}", "r") as source:
    reader = csv.reader(source)
    header = next(reader)
    emailIndex = header.index("Email")
    emails = []

    with open(f"./{filepath}/web-users-filtered.csv", "w") as result:
        writer = csv.writer(result)
        writer.writerow(header)

        for row in reader:
            email = row[emailIndex]
            if email and re.match(r"[^@]+@[^@]+\.[^@]+", email) and email.lower() not in emails:
                emails += [email.lower()]
                print(email)
                writer.writerow(row)
