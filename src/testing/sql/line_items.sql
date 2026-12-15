SELECT li.productId, COUNT(*) AS item_count
FROM mid_city.commerce_lineitems as li
JOIN mid_city.commerce_orders as o ON li.orderId = o.id
WHERE li.productId <> 19297
  AND o.id IN (
    SELECT orderId
    FROM mid_city.commerce_lineitems
    WHERE productId = 19297
  )
GROUP BY li.productId
ORDER BY item_count DESC
LIMIT 5;