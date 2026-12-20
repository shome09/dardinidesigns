# Product Batches plugin task context

- Read the [workspace instructions](../../AGENTS.md),
  [repository map](../../REPOSITORY_MAP.md), [change log](CHANGELOG.md)
  and [batch setup](../../PRODUCT_BATCH_SETUP.md) before each task.
- Re-read current code and preserve existing edits. Log plugin changes here
  separately from Admin, Sales and environment-copy histories.
- Verify manual-order FIFO, order-only pricing, retries and restoration when
  changing inventory. Preserve the existing Sales and public checkout paths.
- Use isolated WordPress fixtures for database tests. Installing this source on
  a configured store is a separate deployment; older ZIPs lack manual sales.
