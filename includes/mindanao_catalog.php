<?php
/**
 * Shared catalog of agricultural products grown in Mindanao.
 * Used by my-products.php (product selector), market.php (filter) and
 * products.php, so the names always match.
 *
 * To add a product: add it under a category in mindanao_catalog().
 * To add varieties: add it to mindanao_varieties() (key = exact product name).
 */

if (!function_exists('mindanao_catalog')) {

    function mindanao_catalog(): array
    {
        return [
            'Fruits' => [
                'Banana', 'Mango', 'Pomelo', 'Papaya(ripe)', 'Jackfruit(ripe)',
                'Calamansi', 'Pineapple', 'Coconut', 'Watermelon',
            ],
            'Vegetables' => [
                'Kangkong', 'Chayote', 'Ampalaya (Bitter Gourd)',
                'String Beans (Sitao)', 'Squash(kalabasa', 'Upo', 'Kangkong', 'Cabbage', 'Potato', 'Cassava',
            ],
        ];
    }

    /**
     * Varieties per product (shown in the Variety dropdown and Market Prices filter).
     * Key must match the product name in mindanao_catalog() exactly.
     * Products that are not listed here simply have no Variety dropdown.
     */
    function mindanao_varieties(): array
    {
        return [
            'Banana'   => ['Latundan', 'Lakatan', 'Saba', 'Cavendish'],
            'Mango'    => ['Carabao', 'Pico', 'Indian'],
            'Durian'   => ['Puyat', 'Arancillo', 'Duyaya', 'Chanee', 'Monthong'],
            'Pineapple' => ['Smooth Cayenne', 'Formosa'],
            'Coconut'  => ['Buko (Young)', 'Mature'],
            'Pomelo'   => ['Magallanes', 'Native'],
            'Tomato'   => ['Native', 'Diamante Max', 'Cherry'],
            'Eggplant' => ['Long Purple', 'Round'],
            'Squash'   => ['Kalabasa (Native)', 'Kabocha'],
        ];
    }

    /** Exact catalog spelling of a variety for a product (case-insensitive), or null. */
    function mindanao_variety_name(string $product, string $variety): ?string
    {
        $exactProduct = mindanao_product_name($product) ?? $product;
        foreach (mindanao_varieties()[$exactProduct] ?? [] as $v) {
            if (strcasecmp($v, $variety) === 0) {
                return $v;
            }
        }
        return null;
    }

    /** Flat list: product name => category */
    function mindanao_product_map(): array
    {
        $map = [];
        foreach (mindanao_catalog() as $category => $names) {
            foreach ($names as $name) {
                $map[$name] = $category;
            }
        }
        return $map;
    }

    /** Category of a catalog product (case-insensitive), or null if not in the catalog. */
    function mindanao_product_category(string $name): ?string
    {
        foreach (mindanao_product_map() as $productName => $category) {
            if (strcasecmp($productName, $name) === 0) {
                return $category;
            }
        }
        return null;
    }

    /** Exact catalog spelling of a product name, or null. */
    function mindanao_product_name(string $name): ?string
    {
        foreach (array_keys(mindanao_product_map()) as $productName) {
            if (strcasecmp($productName, $name) === 0) {
                return $productName;
            }
        }
        return null;
    }

    /**
     * Emoji icon per product (used when there is no image in images/products/).
     * Older products that are no longer in the catalog keep their icon.
     */
    function mindanao_product_icon(string $name): ?string
    {
        $icons = [
            'Banana' => '🍌', 'Lakatan Banana' => '🍌', 'Saba Banana' => '🍌',
            'Mango' => '🥭', 'Durian' => '🌵', 'Pineapple' => '🍍', 'Coconut' => '🥥',
            'Pomelo' => '🍊', 'Mangosteen' => '🍇', 'Lanzones' => '🍈', 'Marang' => '🍈',
            'Rambutan' => '🍒', 'Papaya' => '🍈', 'Calamansi' => '🍋', 'Watermelon' => '🍉',
            'Jackfruit' => '🍈', 'Avocado' => '🥑', 'Dragon Fruit' => '🐉',
            'Tomato' => '🍅', 'Eggplant' => '🍆', 'Squash' => '🎃',
            'Ampalaya (Bitter Gourd)' => '🥒', 'String Beans (Sitaw)' => '🫛', 'Okra' => '🌿',
            'Kangkong' => '🌿', 'Cabbage' => '🥬', 'Carrots' => '🥕', 'Potato' => '🥔',
            'Pechay' => '🥬', 'Lettuce' => '🥬', 'Bell Pepper' => '🫑', 'Chili Pepper' => '🌶️',
            'Cucumber' => '🥒', 'Cauliflower' => '🥦', 'Onion' => '🧅',
            'Rice' => '🌾', 'Corn' => '🌽', 'Sorghum' => '🌾',
            'Cassava' => '🥔', 'Sweet Potato (Kamote)' => '🍠', 'Gabi (Taro)' => '🥔',
            'Ube' => '🍠', 'Ginger' => '🫚', 'Turmeric' => '🫚',
            'Cacao' => '🍫', 'Coffee' => '☕', 'Copra' => '🥥', 'Abaca Fiber' => '🌿',
            'Rubber' => '🌳', 'Oil Palm' => '🌴', 'Sugarcane' => '🎋', 'Black Pepper' => '⚫',
        ];

        foreach ($icons as $productName => $icon) {
            if (strcasecmp($productName, $name) === 0) {
                return $icon;
            }
        }
        return null;
    }

    function mindanao_locations(): array
    {
        return [
            'Baganga', 'Banaybanay', 'Boston', 'Caraga',
            'Cateel', 'Governor Generoso', 'Lupon',
            'Manay', 'San Isidro', 'Tarragona',
            'Mati City',
        ];
    }

    /**
     * Ensure the products table has a variety column.
     */
    function mindanao_ensure_variety_column(PDO $pdo): void
    {
        $stmt = $pdo->query(
            "SHOW COLUMNS FROM `products` LIKE 'variety'"
        );

        if (!$stmt->fetch()) {
            $pdo->exec(
                "ALTER TABLE `products`
                 ADD COLUMN `variety` VARCHAR(100) NULL AFTER `name`"
            );
        }
    }

}
