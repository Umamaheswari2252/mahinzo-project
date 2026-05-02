<?php
require_once __DIR__ . '/includes/config.php';

$is_embed = isset($_GET['embed']) && $_GET['embed'] === '1';
if (!$is_embed) {
    require_once __DIR__ . '/includes/header.php';
} else {
    // Load Font Awesome and BASE_CONFIG for embed mode
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">';
    echo '<script src="' . asset_version('js/config.js') . '"></script>';
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$items = [];

if ($userId > 0) {
    $stmt = $pdo->prepare("
        SELECT
            w.id,
            w.product_master_id,
            pm.display_name AS product_name,
            pm.image_path,
            pm.tamil_name
        FROM wishlist w
        LEFT JOIN product_master pm ON pm.id = w.product_master_id
        WHERE w.user_id = ?
        ORDER BY w.created_at DESC
    ");
    $stmt->execute([$userId]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<?php if (!$is_embed): ?>
<div class="wishlist-header">
    <button onclick="history.back()" class="back-btn" type="button">
        &larr; Back
    </button>
    <h2 class="section-title">My Wishlist</h2>
</div>
<?php endif; ?>

<div class="wishlist-container">
    <?php if ($is_embed): ?>
    <h2 class="wishlist-embed-title">My Wishlist</h2>
    <?php endif; ?>

    <?php if (!$userId): ?>
        <p style="text-align:center;">Please login to view your wishlist.</p>
    <?php elseif (empty($items)): ?>
        <p id="wishlist-empty-state" style="text-align:center;">Your wishlist is empty.</p>
    <?php else: ?>
        <p id="wishlist-empty-state" style="text-align:center; display:none;">Your wishlist is empty.</p>

        <div class="wishlist-grid" id="wishlistGrid">
        <?php foreach ($items as $item):
            $image = $item['image_path']
                ? image_url($item['image_path'])
                : frontend_asset('images/no-image.png');
        ?>
            <article class="wishlist-card" data-wishlist-card>
                <button
                    type="button"
                    class="wishlist-page-heart is-wishlisted"
                    data-pmid="<?= (int)$item['product_master_id'] ?>"
                    aria-label="Remove from wishlist"
                    title="Remove from wishlist"
                >
                    <i class="fa-solid fa-heart"></i>
                </button>

                <a class="wishlist-card-link" href="product_view.php?pmid=<?= (int)$item['product_master_id'] ?>" target="<?= $is_embed ? '_parent' : '_self' ?>">
                    <div class="wishlist-card-image">
                        <img src="<?= htmlspecialchars($image) ?>" alt="<?= htmlspecialchars($item['product_name'] ?? '') ?>">
                    </div>

                    <div class="wishlist-card-name">
                        <?= htmlspecialchars($item['product_name'] ?? 'Product') ?>
                        <?php if (!empty($item['tamil_name'])): ?>
                            <div class="wishlist-card-tamil"><?= htmlspecialchars($item['tamil_name']) ?></div>
                        <?php endif; ?>
                    </div>
                </a>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const wishlistGrid = document.getElementById('wishlistGrid');
    const emptyState = document.getElementById('wishlist-empty-state');

    document.querySelectorAll('.wishlist-page-heart').forEach((button) => {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();

            const productMasterId = parseInt(button.dataset.pmid || '0', 10);
            const card = button.closest('[data-wishlist-card]');

            if (!productMasterId || !card || button.dataset.loading === 'true') {
                return;
            }

            button.dataset.loading = 'true';
            button.classList.add('is-removing');
            button.classList.remove('is-wishlisted');

            const icon = button.querySelector('i');
            if (icon) {
                icon.classList.remove('fa-solid');
                icon.classList.add('fa-regular');
            }

            fetch(BASE_CONFIG.ajax('wishlist_actions.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=remove&product_master_id=${productMasterId}`
            })
            .then((response) => response.json())
            .then((data) => {
                if (!data.ok) {
                    throw new Error(data.error || 'Failed to remove item');
                }

                card.classList.add('wishlist-card--removing');

                setTimeout(() => {
                    card.remove();

                    if (wishlistGrid && wishlistGrid.children.length === 0 && emptyState) {
                        wishlistGrid.style.display = 'none';
                        emptyState.style.display = 'block';
                    }
                }, 260);
            })
            .catch((error) => {
                console.error('Wishlist remove error:', error);
                delete button.dataset.loading;
                button.classList.remove('is-removing');
                button.classList.add('is-wishlisted');

                if (icon) {
                    icon.classList.remove('fa-regular');
                    icon.classList.add('fa-solid');
                }
            });
        });
    });
});
</script>

<style>
.wishlist-container {
    max-width: 1460px;
    margin: 0 auto;
    padding: 20px;
}

.wishlist-embed-title {
    font-size: 24px;
    font-weight: 600;
    margin-bottom: 20px;
    color: #1f2937;
}

.wishlist-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(232px, 1fr));
    gap: 20px;
    max-width: 100%;
}

.wishlist-card {
    position: relative;
    overflow: hidden;
    padding: 9px 16px 20px;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: opacity 0.24s ease, transform 0.24s ease;
}

.wishlist-card-link {
    display: block;
    color: inherit;
    text-decoration: none;
    padding-top: 12px;
}

.wishlist-card-image {
    padding-top: 0px;
}

.wishlist-page-heart {
    position: absolute;
    top: 10px;
    left: 16px;
    width: 38px;
    height: 38px;
    border-radius: 999px;
    border: 1px solid rgba(239, 68, 68, 0.18);
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    z-index: 3;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.12);
    transition: transform 0.2s ease, background 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
}

.wishlist-page-heart i {
    font-size: 18px;
    color: #ef4444;
    transition: color 0.2s ease, transform 0.2s ease;
}

.wishlist-page-heart:hover {
    transform: scale(1.08);
    box-shadow: 0 14px 28px rgba(239, 68, 68, 0.2);
}

.wishlist-page-heart.is-removing {
    background: #ef4444;
    border-color: #ef4444;
}

.wishlist-page-heart.is-removing i {
    color: #ffffff;
    transform: scale(0.95);
}

.wishlist-card--removing {
    opacity: 0;
    transform: scale(0.92);
    pointer-events: none;
}

.wishlist-card-image img {
    height: 129px;
    object-fit: contain;
}

.wishlist-card-name {
    margin-top: 14px;
    font-size: 16px;
    line-height: 1.3;
}

.wishlist-card-tamil {
    margin-top: 8px;
    font-size: 13px;
    line-height: 1.35;
}
@media (max-width: 400px){
        .wishlist-page-heart {
        top: 7px;
        left: 9px;
        width: 30px;
        height: 30px;
    }

}
@media (max-width: 500px) {
    .wishlist-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 10px;
        width: 95%;
    }
    .wishlist-container {
    max-width: 1460px;
    margin: 0 auto;
    padding: 0px !important;
}
    .back-btn {
    margin-left: 0px !important;
    background: #f3f4f6;
    border: none;
    padding: 8px 14px;
    border-radius: 10px;
    font-size: 14px;
    cursor: pointer;
    font-weight: 600;
    transition: 0.2s;
}

.back-btn:hover {
    background: #e5e7eb;
    }

    .wishlist-card {
        padding: 8px;
    }

    .wishlist-card-link {
        padding-top: 8px;
    }

    .wishlist-card-image {
        padding-top: 6px;
    }

    .wishlist-card-image img {
        height: 93px;
        object-fit: contain;
    }

    .wishlist-card-name {
        font-size: 13px;
    }

    .wishlist-card-tamil {
        font-size: 11px;
    }

    .wishlist-page-heart {
        top: 7px;
        left: 9px;
        width: 30px;
        height: 30px;
    }
}

@media (min-width: 501px) and (max-width: 700px) {
    .wishlist-grid {
        grid-template-columns: repeat(3, 1fr);
        width: 95%;
    }
}

@media (min-width: 701px) and (max-width: 900px) {
    .wishlist-grid {
        grid-template-columns: repeat(4, 1fr);
        width: 95%;
    }
}

.back-btn {
    margin-left: 45px;
    background: #f3f4f6;
    border: none;
    padding: 8px 14px;
    border-radius: 10px;
    font-size: 14px;
    cursor: pointer;
    font-weight: 600;
    transition: 0.2s;
}

.back-btn:hover {
    background: #e5e7eb;
}
</style>

<?php if (!$is_embed) {
    require_once __DIR__ . '/includes/footer.php';
} ?>
