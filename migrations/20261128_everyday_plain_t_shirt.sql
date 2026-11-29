-- Keep the existing product slug so saved product links continue to work.
UPDATE products
SET name = 'Everyday Plain T-Shirt',
    description = 'A comfortable plain T-shirt for everyday wear.'
WHERE slug = 'everyday-plaid-shirt';
