/*
 * 80 mm thermal slip for bills and credit notes ("Print 80 mm" buttons).
 *
 * The on-screen bill is laid out for A4: nine item columns and a five-column totals box, which do not fit on
 * an 80 mm roll. This takes a copy of it and rearranges it for the narrow paper, then sizes the page to the
 * length of the slip so the printer does not feed blank paper or cut a long bill in two.
 */
(function () {
    const PAPER_MM = 80;
    const PRINT_MM = 72; // printable width of an 80 mm head

    const CSS = `
        html, body { margin: 0; padding: 0; }
        body { width: ${PRINT_MM}mm; margin: 0 auto; font-family: 'Courier New', Courier, monospace;
               font-size: 11px; font-weight: 700; line-height: 1.3; color: #000; }
        h1, h2, h3 { text-align: center; margin: 2px 0; padding: 3px 0; font-size: 17px;
                     border-top: 1px dashed #000; border-bottom: 1px dashed #000; }
        p { margin: 1px 0; overflow-wrap: anywhere; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 1px 2px; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
        .num { text-align: right; white-space: nowrap; padding-left: 7px; }
        .slip-items thead th { border-top: 1px dashed #000; border-bottom: 1px dashed #000; }
        .slip-items .name td { padding-top: 3px; }
        .slip-items td:first-child:not([colspan]), .slip-items th:first-child { white-space: nowrap; }
        .slip-totals { border-top: 1px dashed #000; border-bottom: 1px dashed #000; margin-top: 3px; }
        .slip-totals tr:last-child td { font-size: 13px; }
        .text-center, .address, .note { text-align: center; }
        .address, .note { margin-top: 6px; font-size: 10px; }
    `;

    const el = (tag, text, className) => {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
    };
    const row = (cells, className) => {
        const tr = el('tr', undefined, className);
        cells.forEach(cell => tr.appendChild(cell));
        return tr;
    };
    const clean = cell => (cell ? cell.textContent.replace(/\/-/g, '').replace(/\s+/g, ' ').trim() : '');

    // SNo, Brand, Medicine, Qty, Pack, MRP, GST Rate, GST Amount, Amount → two short lines per item.
    function compactItems(root) {
        const source = root.querySelector('#invoice_table');
        if (!source) return;

        const table = el('table', undefined, 'slip-items');
        const head = table.createTHead();
        head.appendChild(row([el('th', 'Item / GST'), el('th', 'Qty', 'num'), el('th', 'MRP', 'num'), el('th', 'Amount', 'num')]));
        const body = table.createTBody();

        source.querySelectorAll('tbody tr').forEach(tr => {
            const c = Array.from(tr.children).map(clean);
            if (c.length < 9) return;
            const [sno, brand, medicine, qty, pack, mrp, gstRate, gstAmount, amount] = c;

            const name = el('td', `${sno}. ${medicine} (${brand}) ${pack}`);
            name.colSpan = 4;
            body.appendChild(row([name], 'name'));
            body.appendChild(row([
                el('td', `GST ${gstRate}: ${gstAmount}`),
                el('td', qty, 'num'),
                el('td', mrp, 'num'),
                el('td', amount, 'num'),
            ]));
        });

        source.replaceWith(table);
    }

    // Taxable / CGST / SGST / Total tax / Grand total side by side → one per line.
    function stackTotals(root) {
        const marker = root.querySelector('.taxableValue');
        const source = marker && marker.closest('table');
        if (!source) return;

        const labels = Array.from(source.querySelectorAll('thead th')).map(clean);
        const values = Array.from(source.querySelectorAll('tbody td')).map(clean);
        const table = el('table', undefined, 'slip-totals');
        const body = table.createTBody();
        labels.forEach((label, i) => body.appendChild(row([el('td', label), el('td', values[i] || '0.00', 'num')])));

        source.replaceWith(table);
    }

    window.printThermalSlip = function (areaId, title) {
        const area = document.getElementById(areaId);
        if (!area) return;

        const copy = area.cloneNode(true);
        // Anything hidden on screen stays off the slip; the A4 inline styles are dropped.
        copy.querySelectorAll('[style]').forEach(node => {
            if (node.style.display === 'none') node.remove();
            else node.removeAttribute('style');
        });
        compactItems(copy);
        stackTotals(copy);

        const printWindow = window.open('', '', 'height=600,width=420');
        if (!printWindow) {
            alert('The print window was blocked. Please allow pop-ups for this page.');
            return;
        }
        const doc = printWindow.document;
        doc.write(`<html><head><title>${title || 'Print'}</title><style>${CSS}</style></head><body>${copy.innerHTML}</body></html>`);
        doc.close();

        // Page length = slip length. Never shorter than the width, or the browser turns it landscape.
        const lengthMm = Math.max(PAPER_MM + 5, Math.ceil(doc.body.scrollHeight * 25.4 / 96) + 8);
        const page = doc.createElement('style');
        page.textContent = `@page { size: ${PAPER_MM}mm ${lengthMm}mm; margin: 0; }`;
        doc.head.appendChild(page);

        printWindow.print();
    };

    // Any button with data-slip="<id of the bill or credit note>" prints it on the 80 mm roll.
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-slip]');
        if (button) window.printThermalSlip(button.dataset.slip, 'Print');
    });
})();
