<?php
require_once __DIR__ . '/../includes/header.php';
?>
<style>
/* ==========================
   CARD (MAHINZO THEME)
========================== */
.card {
    background:#fff;
    padding:22px;
    border-radius:10px;

    /* Violet brand top border */
    border-top:5px solid #530862;

    box-shadow:0 3px 10px rgba(0,0,0,0.12);
    font-family:"Times New Roman",serif;
}

/* ==========================
   SCAN INPUT BOX
========================== */
#scanbox {
    width:20%;
    padding:14px;
    font-size:20px;

    /* Violet border */
    border:2px solid #530862;
    border-radius:8px;

    color:#530862;
}

#scanbox:focus {
    outline:none;
    border-color:#530862;
    box-shadow:0 0 0 3px rgba(83,8,98,0.25);
}

/* ==========================
   OUTPUT BOX
========================== */
#out {
    margin-top:14px;
    padding:12px;

    background:#f9f2ff; /* soft violet */
    border-radius:8px;

    color:#530862;
    font-size:16px;
    font-weight:600;
}

/* ==========================
   KEY VALUE HIGHLIGHT
========================== */
.kv {
    font-weight:700;
    color:#530862;
}
</style>


<div class="card">
    <h2>Scanner Test</h2>
    <p>Focus the box below and scan a barcode with your USB scanner.</p>

    <input id="scanbox" placeholder="Click here and scan…" autofocus>

    <div id="out">Scanned data will appear here.</div>
</div>

<script>
const scanbox = document.getElementById('scanbox');
const out = document.getElementById('out');

scanbox.addEventListener('keypress', async function(e){
    if (e.key === 'Enter') {
        const code = this.value.trim();
        if (!code) return;
        out.innerHTML = 'Looking up barcode...';
        this.value = '';

        try {
            const res = await fetch('scanner_test_api.php?code=' + encodeURIComponent(code));
            const j = await res.json();

            if (j.status === 'ok') {
                out.innerHTML = `
                    <div><span class="kv">Product:</span> ${escapeHtml(j.product)}</div>
                    <div><span class="kv">Company:</span> ${escapeHtml(j.company || '-')}</div>
                    <div><span class="kv">Variant:</span> ${escapeHtml(j.variant)}</div>
                    <div><span class="kv">Batch:</span> ${escapeHtml(j.batch_no || '')}</div>
                    <div><span class="kv">Selling Price:</span> ₹${Number(j.selling).toFixed(2)}</div>
                    <div><span class="kv">Available Qty:</span> ${Number(j.qty)}</div>
                    <div><span class="kv">MFG / EXP:</span> ${j.mfg_date || '-'} / ${j.exp_date || '-'}</div>
                    <div style="margin-top:8px;"><span class="kv">Barcode:</span> ${escapeHtml(j.barcode)}</div>
                `;
            } else {
                out.innerHTML = `
                    <span style="color:#b10000;font-weight:bold;">Barcode not found</span><br>
                    <div style="margin-top:6px;">Scanned: ${escapeHtml(code)}</div>
                `;
            }
        } catch (err) {
            out.innerHTML = 'Error: ' + err.message;
        }
    }
});

function escapeHtml(s) {
    return String(s||'').replace(/[&<>"'\/]/g, function(c){
        return ({
            '&':'&amp;',
            '<':'&lt;',
            '>':'&gt;',
            '"':'&quot;',
            "'":"&#39;",
            '/':'&#47;'
        })[c];
    });
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>