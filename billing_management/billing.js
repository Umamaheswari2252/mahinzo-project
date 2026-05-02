// billing.js
(() => {
  // items array: each item => { product_id, variant_id, name, barcode, price, qty, total }
  let items = [];

  // helpers
  const qs = s => document.querySelector(s);
  const qsa = s => Array.from(document.querySelectorAll(s));
  const formatCurrency = v => {
    v = Number(v || 0).toFixed(2);
    return '₹' + v.replace(/\B(?=(\d{3})+(?!\d))/g, ",");
  };

  // DOM
  const barcodeInput = qs('#barcode');
  const itemsTable = qs('#items_table');
  const itemsTbody = qs('#items_table tbody');
  const emptyNotice = qs('#empty_notice');
  const subtotalText = qs('#subtotal_text');
  const saveBtn = qs('#saveBtn');
  const savePrintBtn = qs('#savePrintBtn');
  const clearBtn = qs('#clearBtn');

  // focus barcode
  function focusBarcode() { setTimeout(()=>barcodeInput.focus(),50); }

  // add item by barcode (AJAX lookup)
  async function addItemByBarcode(barcode) {
    if (!barcode || barcode.trim()==='') return;
    try {
      const res = await fetch(`billing.php?action=lookup&barcode=${encodeURIComponent(barcode.trim())}`);
      const json = await res.json();
      if (!json.success) {
        alert(json.message || 'Product not found');
        return;
      }
      const p = json.product;
      // If already in items (same variant_id or barcode), increment qty
      const existing = items.find(it => (it.variant_id && it.variant_id == p.variant_id) || it.barcode === p.barcode);
      if (existing) {
        existing.qty = Number(existing.qty) + 1;
        existing.total = Number(existing.qty) * Number(existing.price || 0);
      } else {
        items.push({
          product_id: p.product_id || null,
          variant_id: p.variant_id || null,
          name: (p.product_name || '') + (p.variant_label ? ' - ' + p.variant_label : ''),
          barcode: p.barcode || '',
          price: Number(p.price || 0).toFixed(2),
          qty: 1,
          total: Number(p.price || 0).toFixed(2)
        });
      }
      renderItems();
    } catch (e) {
      console.error(e);
      alert('Lookup failed');
    }
  }

  // render items
  function renderItems() {
    if (items.length === 0) {
      itemsTable.style.display = 'none';
      emptyNotice.style.display = 'block';
      subtotalText.innerText = formatCurrency(0);
      itemsTbody.innerHTML = '';
      focusBarcode();
      return;
    }
    itemsTable.style.display = '';
    emptyNotice.style.display = 'none';
    itemsTbody.innerHTML = '';
    let subtotal = 0;
    items.forEach((it, idx) => {
      const tr = document.createElement('tr');

      const tdName = document.createElement('td');
      tdName.innerText = it.name || it.barcode;
      tr.appendChild(tdName);

      const tdPrice = document.createElement('td');
      tdPrice.innerText = formatCurrency(it.price);
      tr.appendChild(tdPrice);

      const tdQty = document.createElement('td');
      const qtyInput = document.createElement('input');
      qtyInput.type = 'number';
      qtyInput.min = '0';
      qtyInput.step = '1';
      qtyInput.value = it.qty;
      qtyInput.className = 'qty-input';
      qtyInput.addEventListener('change', (e) => {
        const v = Number(e.target.value || 0);
        if (v <= 0) {
          // remove item
          items.splice(idx,1);
        } else {
          it.qty = v;
          it.total = (Number(it.price) * it.qty).toFixed(2);
        }
        renderItems();
      });
      tdQty.appendChild(qtyInput);
      tr.appendChild(tdQty);

      const tdTotal = document.createElement('td');
      tdTotal.innerText = formatCurrency(it.total);
      tr.appendChild(tdTotal);

      const tdAction = document.createElement('td');
      const del = document.createElement('span');
      del.innerText = 'Delete';
      del.className = 'delete-link';
      del.addEventListener('click', () => {
        items.splice(idx,1);
        renderItems();
      });
      tdAction.appendChild(del);
      tr.appendChild(tdAction);

      itemsTbody.appendChild(tr);

      subtotal += Number(it.total);
    });

    subtotalText.innerText = formatCurrency(subtotal);
    focusBarcode();
  }

  // clear all
  function clearAll() {
    if (!confirm('Clear current bill?')) return;
    items = [];
    qs('#customer_name').value = '';
    qs('#customer_phone').value = '';
    qs('#customer_address').value = '';
    renderItems();
  }

  // save bill (POST to save_bill.php)
  async function saveBill(openPrint = false) {
    if (items.length === 0) {
      alert('Add at least one item before saving.');
      return;
    }
    const payload = {
      customer_name: qs('#customer_name').value.trim(),
      customer_phone: qs('#customer_phone').value.trim(),
      customer_address: qs('#customer_address').value.trim(),
      items: items
    };

    try {
      saveBtn.disabled = true;
      savePrintBtn.disabled = true;

      const res = await fetch('save_bill.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const json = await res.json();
      if (json.success) {
        alert('Bill saved successfully (Bill No: ' + json.bill_no + ')');
        if (openPrint && json.bill_id) {
          window.open('print_bill.php?bill_id=' + json.bill_id, '_blank');
        }
        // after save, reset
        clearAll();
      } else {
        alert('Save failed: ' + (json.message || 'Unknown error'));
      }
    } catch (e) {
      console.error(e);
      alert('Save error');
    } finally {
      saveBtn.disabled = false;
      savePrintBtn.disabled = false;
    }
  }

  // events
  barcodeInput.addEventListener('keypress', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      const v = barcodeInput.value.trim();
      if (v !== '') {
        addItemByBarcode(v);
        barcodeInput.value = '';
      }
    }
  });

  saveBtn.addEventListener('click', (e) => { e.preventDefault(); saveBill(false); });
  savePrintBtn.addEventListener('click', (e) => { e.preventDefault(); saveBill(true); });
  clearBtn.addEventListener('click', (e) => { e.preventDefault(); clearAll(); });

  // initial focus
  window.addEventListener('load', () => {
    renderItems();
    focusBarcode();
  });

})();
