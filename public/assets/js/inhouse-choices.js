// Works out what an inhouse medicine can be billed as, from its own stock rows and Admin's
// price charts. Used by the Customer and Staff billing pages, where the choice narrows in
// this order: Pack -> Category -> Sub Category -> Price.
(function (global) {
    // Every inhouse medicine can also be billed as a mother tincture mix.
    const MIX = 'MT-MIX';
    const MIX_SOURCE = 'Mother Tincture';

    // "15 ML" and "15ml" are the same pack.
    const packKey = name => String(name ?? '').replace(/\s+/g, '').toLowerCase();

    // rows:   the product-options rows of ONE inhouse medicine (one per pack it is listed in)
    // charts: price chart entries {category_id, category_name, sub_category_name, pack_name, pattern, price}
    // returns [{packKey, packName, category, subCategory, price, inhouseId, own}]
    function build(rows, charts) {
        const found = new Map();
        if (!rows.length) return [];

        const name = String(rows[0].product_name).toLowerCase();
        const add = (entry, rank) => {
            const key = [entry.category, entry.subCategory, entry.packKey].join('|');
            const current = found.get(key);
            if (!current || rank > current.rank) found.set(key, Object.assign(entry, { rank }));
        };
        // The bill line points at the medicine's row in the same pack, if it has one.
        const rowFor = (key, categoryId) =>
            rows.find(r => packKey(r.pack_name) === key && (categoryId === null || r.category_id === categoryId)) ||
            rows.find(r => categoryId === null || r.category_id === categoryId) ||
            rows[0];

        // 1. The medicine's own category. Its listed price is the fallback where the chart has nothing.
        rows.forEach(r => add({
            packKey: packKey(r.pack_name), packName: r.pack_name,
            category: r.category_name, subCategory: r.sub_category_name,
            price: Number(r.price_name), inhouseId: r.inhouse_product_id, own: true,
        }, 0));

        const ownCategories = new Map(rows.map(r => [r.category_id, r]));
        ownCategories.forEach((ownRow, categoryId) => {
            charts.filter(c => c.category_id === categoryId).forEach(c => {
                // Some charts (Dose, Dilution, ...) price by product name; the longest match wins.
                const pattern = String(c.pattern ?? '').toLowerCase();
                if (pattern && !name.includes(pattern)) return;
                const key = packKey(c.pack_name);
                add({
                    packKey: key, packName: c.pack_name,
                    category: ownRow.category_name, subCategory: c.sub_category_name ?? ownRow.sub_category_name,
                    price: Number(c.price), inhouseId: rowFor(key, categoryId).inhouse_product_id, own: true,
                }, 1 + pattern.length);
            });
        });

        // 2. MT-MIX: sub-category, pack and price straight from the Mother Tincture chart.
        charts.filter(c => c.category_name === MIX_SOURCE && !c.pattern && c.sub_category_name).forEach(c => {
            const key = packKey(c.pack_name);
            add({
                packKey: key, packName: c.pack_name,
                category: MIX, subCategory: c.sub_category_name,
                price: Number(c.price), inhouseId: rowFor(key, null).inhouse_product_id, own: false,
            }, 1);
        });

        // A zero on a chart means "no price set yet", not "free".
        return Array.from(found.values()).filter(c => c.price > 0);
    }

    // The pack list: the medicine's own kind of unit first (ml, gm, ...), smallest first.
    function packs(choices) {
        const list = new Map();
        choices.forEach((c, order) => {
            const seen = list.get(c.packKey);
            if (seen) { seen.own = seen.own || c.own; return; }
            const size = c.packKey.match(/^(\d*\.?\d+)(ml|gm|g)$/);
            list.set(c.packKey, {
                key: c.packKey, name: c.packName, own: c.own, order,
                unit: size ? size[2] : '', size: size ? parseFloat(size[1]) : 0,
            });
        });

        const all = Array.from(list.values());
        const ownUnit = (all.find(p => p.own) || {}).unit || '';
        const group = p => (p.unit === ownUnit ? 0 : p.unit === 'ml' ? 1 : p.unit ? 2 : 3);
        return all.sort((a, b) => group(a) - group(b) || a.size - b.size || a.order - b.order);
    }

    global.InhouseChoices = { build, packs, MIX };
})(typeof window !== 'undefined' ? window : globalThis);
