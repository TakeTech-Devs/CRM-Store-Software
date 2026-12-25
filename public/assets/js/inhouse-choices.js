// What inhouse medicines and MT-MIX can be billed as. Used by the Customer and Staff billing pages.
(function (global) {
    // "15 ML" and "15ml" are the same pack.
    const packKey = name => String(name ?? '').replace(/\s+/g, '').toLowerCase();
    const sizeOf = key => { const m = key.match(/^(\d*\.?\d+)/); return m ? parseFloat(m[1]) : Infinity; };

    // The packs named by these rows, each once, smallest first.
    function packList(rows) {
        const list = new Map();
        rows.forEach(r => {
            const key = packKey(r.pack_name);
            if (!list.has(key)) list.set(key, { id: key, name: r.pack_name });
        });
        return Array.from(list.values()).sort((a, b) => sizeOf(a.id) - sizeOf(b.id));
    }

    // rows: the product-options rows of ONE inhouse medicine. A zero price means "not priced yet".
    const priced = rows => rows.filter(r => Number(r.price_name) > 0);
    const packs = rows => packList(priced(rows));

    // The medicine's rows in one pack, one per category / sub category. Usually a single one.
    function choices(rows, key) {
        const found = new Map();
        priced(rows).filter(r => packKey(r.pack_name) === key).forEach(r => {
            const id = r.category_name + '|' + r.sub_category_name;
            if (!found.has(id)) found.set(id, r);
        });
        return Array.from(found.values());
    }

    // MT-MIX. chart: the Mother Tincture chart, [{sub_category_name, pack_name, price}].
    const mixPacks = chart => packList(chart);
    const mixChoices = (chart, key) => chart.filter(c => packKey(c.pack_name) === key);

    global.InhouseChoices = { packs, choices, mixPacks, mixChoices };
})(typeof window !== 'undefined' ? window : globalThis);
