# Mid-City

> Description of site here....

| Developer             | Hosting       | CMS     |
| --------------------- | ------------- | ------- |
| Eden Creative         | DigitalOcean  | Craft   |

## Sites

### Production [DO]

    Domain: mid-city.com
    Beta: beta.mid-city.com (this has been turned off)
    IPv4: 146.190.72.165

### Staging [DO]

    Domain: mid-city.edencreative.co
    IPv4: 146.190.72.165

### Local

    Domain: mid-city.test

## Documentation
This project has a lot of custom integrations that can be easy to miss. Some of the core processes are documented here, but please refer to the full documentation on our Google Drive for more information: https://docs.google.com/document/d/1oinBeure2LspmHzwyx21kNiXVkCJ1hUIVFDXW19J4Jg/edit?tab=t.0

## Maintenance
In addition to our standard monthly maintenance, we should regularly take a look at the following:
- Check our feeds and eclipse_feed_dates table to make sure feeds have been running correctly
-- Check the queue for any long paginated feeds that may be stuck running
- Check no-results search log emails for anything we can learn from to improve the search

## Local Setup

This project runs on php 8.1+

After pulling updates to the repository, make sure to run the following to sync migrations and config changes:

    ```
    php craft clear-caches/all
    php craft migrate/all
    php craft project-config/apply
    ```

MySQL settings:

Disable MySQL ONLY_FULL_GROUP_BY
- This MySQL setting is enabled by default. However, one of our custom queries is built in a way that is incompatible with this setting, and will throw errors on search pages. This setting needs to be disabled.
- How: https://stackoverflow.com/questions/23921117/disable-only-full-group-by
- Explanation of ONLY_FULL_GROUP_BY: https://dev.mysql.com/doc/refman/8.4/en/group-by-handling.html


### Requirements

The project assumes you have Node.js and Gulp already installed.

To get Nodje.s you can download it from [nodejs.org](https://nodejs.org/).

Once node is installed you can install Gulp and Bower by running the following commands:

```
npm install -g gulp
```


### Getting Started

1. Create a new project folder and clone the repo.
    ```
    mkdir mid-city
    cd mid-city
    git clone git@github.com:edencreativeco/mid-city.git
    ```

2. Use Node version 19
    ```
    nvm use 19
    ```

3. Configure local CMS install
Duplicate `.env.example` in the project's root folder, renaming it to `.env`

Edit the .env file, replacing variables with your appropriate settings.

In particular, you will need to define your ECLIPSE_API (generally use sandbox for testing), ECLIPSE_USER, and ECLIPSE_PASSWORD

4. Install development dependencies
    
    ```
    npm install
    composer install
    ```


### Product Import

This was used for initial setup, and can be ignored (assuming you already have your database set up)

1. Run LSI Product Import Feed

2. In the terminal, run php craft commerce/product-import/uoms [initialOffset]

3. Set featured images on categories: php craft commerce/product-import/set-category-images

### Gulp Commands

```bash
# Starts a development server and watches for changes
gulp

# Builds and compiles for production
gulp build

# Cleans public asset folder
gulp clean

# Compiles stylesheets
gulp styles

# Compiles vendor scripts
gulp vendor

# Compiles JavaScripts
gulp scripts

# Compiles and minifies images via imagemin
gulp images

# Moves static files to the public directory
gulp files

# Moves custom fonts from `src/fonts` to `web/assets/fonts`
gulp fonts

# Moves static assets fonts from `src/static` to `web/assets/fonts`
gulp static
```


## Eclipse
Documentation:  https://igate.mid-city.com:5000/swagger/index.html

Find credentials in 1Pass (username "craft" or "eden" should work. "Craft" is used by the website)

### Accounts and Users
- Customer Accounts represent a business/organization - this is the billable entry
    - Some customer accounts are “related” to other accounts, which allows ship-to IDs / addresses from those other accounts
    - Unless otherwise specified, the BillToId is the same as the eclipse ID. Some accounts have a different Bill To ID defined in the CMS (also synced from eclipse)
    - Also, be aware of “isShipTo” and “isConsignment” settings under the AddressInfo tab
- Contacts are individual users (correlating to Craft users), each associated with a customer account.

### Orders
- Orders will be split into “Order Generations” for different shipping groups
    - Note that the Eclipse API returns order queries as a list of order GENERATIONS, even if a single order has multiple generations on it.
- Bids are like official quotes. They are not yet placed, until they are confirmed. But we display them along with all other orders.
    - Mid-City is considering adding functionality to confirm a bid on the website
    - Bids should ONLY be confirmable if they were placed on the website
        - We can identify this based on the “submitted by” userId for the order, which will only be present if a user placed the order on the website. (different from “orderedBy” in the db, which comes from eclipse)

### Ship Vias
- Defined in eclipse
- WC (“will call”) work a bit differently. And I think right now, only the Elkhart Will Call is enabled and working. Mid-City was in the process of figuring this out and enabling branch-specific will-call ship vias, but then halted progress on it.

### Feed-Me
- Use “@eclipseapi/…” to use url in .env, and apply authentication
- Example query: ?LastModifiedDateAndTimeStampStart={last:orders}&LastModifiedDateAndTimeStampEnd={now}
    - {last:xxxx} will tap into eclipse_feed_dates tracking, and base the timestamp on the last one we used, then updating that timestamp to the current time (minus 2 minutes to make sure we escape the lagtime from eclipse. For example, the last updated timestamp for orders tends to take ~1.5 minutes to be updated in eclipse’s return data).
    - {now} will be replaced with the current timestamp


## Custom Database Tables
- customer_accounts
    - Extends elements
    - Has its own menu in the control panel to create/edit/delete
    - Sync daily from Eclipse
- eclipse_feed_dates
    - Track last-run dates for different keys
- eclipse_queries
    - NOT USED - originally created when we were managing significant performance issues and API bottlenecks related to eclipse. It’s set up to store a unique ID for an eclipse query, so that we can make an asynchronous query from the server, and save the results once they’re available. Then the front-end could check back in every several seconds for the response, and free up the server for other requests while waiting.
- eclipse_session
    - Used for storing eclipse api credentials / session tokens. We really just need one at any given time, which matches the eclipse username set in .env
- commerce_orders
    - Base level for orders, including general information. Viewable in the Control Panel, but we have no CP editing abilities (yet - as of Feb 2025)
- commerce_order_generations
    - This is the index level in the front-end orders panel, and what shows on single invoices. Eclipse sends these back as individual results for an order query
- commerce_lineitems
    - Represents single line items on an order generation.
    - For all commerce tables:
        - orderId represents OUR internal order id (commerce_orders)
        - eclipseOid is the eclipse order ID
        - generationId is eclipse’s ID assigned to generations within an order (each order starts with 1, 2, 3…). This same property is assigned on generations and on line items
        - lineId also starts at 1, 2, 3… to assign the order of lines within a generation
        - itemId refers to our internal Craft element ID for a product on a line item
        - productId refers to the MC# from eclipse
            - These two should generally be redundant, but we track them both just in case.
- commerce_order_statuses
    - Manage these manually in the CMS (Commerce > Order Statuses)
    - These are used to manage order entry statuses. We don’t have a way to sync from eclipse, but we need the mapping of the letter and handle properties so that eclipse data related to status can be translated and used correctly. This should be on Brody from Mid-City to accurately maintain what statuses are listed here.
- mc_bulk_edits
    - Tracks historical records for bulk product updates made in the CMS
    - Used to re-load the properties of a completed bulk update, to quickly edit and re-apply
    - This tool is available under Commerce > Tools
- mc_product_groups
    - Currently only available in the front end account panel
        - Would like to integrate an area in the CMS in the future
    - Properties:
        - Name
        - Category
        - Account ID (eclipse ID of a customer account)
        - OwnerId (the ID of the craft user who created it)
        - Private (Y/N - whether other users in the same Customer Account can view)
        - Description
- mc_product_group_lines
    - Lines within a product group
    - Includes an item, qty, unit, and “position” for custom sorting
- mc_product_specification_index
    - To speed up and improve our product search by various property filters, we created our own search index. This is used in tandem with the searchindex table, and is specifically used for quickly counting the qty of results matching any particular filter in the sidebar, and searching for products based on those filters
    - Attributes are indexed from the product specifications table on every save
    - Matching the property name in a category search parameters will select that property as a searchable trait
    - Search sizes are automatically parsed when saving a product - pulling from title, title override, keywords, etc.
    - Search sizes are prefixed with “_” (ex. _search_size_1, _search_size_2) to store multiple matching sizes, and avoid duplicating any user defined properties
    - Product categories are stored as “_product_type_1” (also supporting multiple) in the form of the category element ID. We use this to quickly count and list the number of results in each category for a product search.


## Terminal Commands & Cron Jobs
** See Mid-City documentation in google drive for more details

## Danger Areas
- FEED-ME INTEGRATION
    - Do not install FeedMe 5.11.0 - batched imports have a bug that breaks our paginated syncing
        - Fix available with FeedMe 5.12.0 and beyond
        - Feeds can process and handle our eclipse last_run_date correctly
        - However, batch pagination still causes problems
        - SOLVE: Make sure every feed-me import using last_run_date has a MAX page size of 100
- Be careful of “product_id” vs. “productId” vs. “item_id” vs. “itemId”.
    - In general, itemId or item_id will refer to the Craft Element ID associated with a Product entry, and productId or product_id will refer to the Eclipse MC number for a product
    - However, these terms and their formatting are sometimes used inconsistently.
- Deployments: Clearing cache during an Order sync
    - Order syncs use Craft’s data cache system to determine when an order’s generations “wrap” from one paginated response to another. Clearing the cache between two paginated responses in a large order sync can throw this logic off, potentially resulting in an order getting out of sync and missing some data.
    - Best Practice: Turn off order syncing when deploying an update, to avoid clearing required cache data during a sync.
- Backups
    - Backups of the SQL database have grown to nearly 8GB. Our external drive (symlinked on the DO server) which receives these large backup files recently filled up its storage capacity (February 2025). When this happens, it can cause a deployment failure on the “Activate Release” step.
    - We solved this by SFTPing into the server and deleting some old backups, and reducing the “backups to keep” variable on the Activate Release step. This is now set to 8 for production and 3 for staging.
    - If this continues, we may need to increase storage capacity, or follow up with Mid-City on their request to sync these backups to another external cloud environment.
- Google Maps
    - Google maps is integrated via front-end javascript. The most recent update to the google maps plugin (version 4.6.3) causes the maps to be loaded asynchronously, which is causing javascript errors and results in the maps failing to load. Need to figure out a way around this before upgrading further.
- CVE Reports
    - Shawn from Mid-City has occasionally sent us vulnerability reports from security scans, reporting CVE vulnerabilities related to openssh before version 9.6. From our investigation, it appears that Ubuntu 22.04 uses version 8.9 with its own patches, which fix the vulnerability issue. As of March 2025, our server uses open ssh version 1:8.9p1-3ubuntu0.11
    - There has not been a consensus from mid-city that this is resolved yet.
    - We may need to look at upgrading Ubuntu from 22.04 to 24.04. However, this comes with some pretty major risks that need to be discussed.
    - Helpful resources:
        - https://www.digitalocean.com/blog/regresshion-vulnerability-recommended-action
        - https://askubuntu.com/questions/1471684/upgrade-openssh-from-v8-9-to-v9-3-on-22-04-2-lts



## TODO
3. Try adding metaFieldsHtml to add "slug" field (example) to custom Elements for slideout support
    protected function metaFieldsHtml(bool $static): string
    {
        return implode('', [
            $this->slugFieldHtml(),
            parent::metaFieldsHtml(),
        ]);
    }

4. Check this: https://craftcms.com/knowledge-base/upgrading-to-craft-3-7#preventing-field-handle-conflicts 
    also for eden hockey plugin

5. Implement cart expiration datetime

6. Run revision pruning: php craft utils/prune-revisions --max-revisions=10 --section="products"

Buy Line Selector - ->required is based on fieldLayout now

RESAVE ON DEPLOY:

php craft resave/formie-forms
php craft resave/formie-submissions
php craft resave/all --with-fields=image10,image2,image3,image4,image5,image9,formSelector,formSelector2,images,images2,image11,image12,storeSelector2,storeSelector3,logo,logo2,products2,products3,gallery,gallery2,posts,posts2,headline,headline2,headline3,headline5,headline6,headline7,headline8,headline9,headline10,headline14,headline16,subtitle,subtitle2,subtitle3,text,text2,text3,text4,phone,phone2,phone3,buttons2,buttons4