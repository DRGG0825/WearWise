# WearWise SQL setup

Run the files in this order when creating a fresh local database:

1. `WearWise_Table_Structure.sql` creates the latest database tables without customer or order data.
2. `WearWise_Data.sql` adds the catalogue, SKU stock, preference options, campaign rows and price history used by the customer web application.

Product photos remain in `web/assets/product-images`. The seed file does not include users, addresses, carts, orders, payment cards or ratings.
