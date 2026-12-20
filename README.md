# Dardini Designs development source

Local development source for the Admin, Sales and DIMS PHP applications.
Start with [the repository map](REPOSITORY_MAP.md) and
[clone/configuration instructions](GITHUB_SOURCE_SETUP.md).

- `admin/`: catalogue, sales administration, invoice editing and Azure sign-in.
- `sales/`: sales catalogue and batch-aware order entry; depends on `admin/`.
- `dims/`: inventory, suppliers, freight and WooCommerce synchronisation.
- `styles/`: shared application styling.
- `wordpress-plugins/dardini-product-batches/`: required batch inventory plugin.

Credentials, uploaded documents, runtime data, database dumps and environment
copies are excluded. A clone needs local configuration before running. Source
publication does not deploy the applications or migrate hosted databases.
