const currencyFormatter = new Intl.NumberFormat('zh-TW', {
    style: 'currency',
    currency: 'TWD',
    maximumFractionDigits: 0,
});

const apiBase = '../api';

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}

function productCard(product) {
    const image = product.image_path
        ? `<img src="../${escapeHtml(product.image_path)}" alt="${escapeHtml(product.name)}">`
        : '<div class="product-placeholder">🍰</div>';

    return `
        <article class="product-card fade-in">
            <div class="product-media">
                ${image}
                ${product.is_featured ? '<span class="badge featured">推薦商品</span>' : '<span class="badge">現貨販售</span>'}
            </div>
            <div class="product-body">
                <div>
                    <h3>${escapeHtml(product.name)}</h3>
                    <p>${escapeHtml(product.description ?? '經典甜點，適合日常分享與節慶送禮。')}</p>
                </div>
                <div class="product-footer">
                    <div>
                        <div class="price">${currencyFormatter.format(Number(product.price ?? 0))}</div>
                        <div class="stock">庫存 ${escapeHtml(product.stock ?? 0)} 件</div>
                    </div>
                    <a class="button secondary" href="./products.html">查看</a>
                </div>
            </div>
        </article>
    `;
}

function bannerCard(banner, index) {
    const gradients = [
        'linear-gradient(135deg, #cf6b40, #f3ab6b)',
        'linear-gradient(135deg, #8b5c47, #d78c61)',
        'linear-gradient(135deg, #b45d31, #f2b07e)',
    ];

    const style = banner.image_path
        ? `background-image: url('../${escapeHtml(banner.image_path)}'); background-size: cover; background-position: center;`
        : `background: ${gradients[index % gradients.length]};`;

    return `
        <a class="banner-card fade-in" href="${escapeHtml(banner.link_url || './products.html')}" style="${style}">
            <div class="banner-title">${escapeHtml(banner.title)}</div>
            <div>把甜點變成今天最值得期待的行程。</div>
            <div class="banner-link">前往查看</div>
        </a>
    `;
}

async function loadHomePage() {
    const heroTitle = document.querySelector('[data-home-title]');
    const heroSubtitle = document.querySelector('[data-home-subtitle]');
    const actionLink = document.querySelector('[data-home-action]');
    const bannerArea = document.querySelector('[data-banners]');
    const featuredArea = document.querySelector('[data-featured]');
    const highlightArea = document.querySelector('[data-highlights]');

    const response = await fetch(`${apiBase}/home.php`);
    const data = await response.json();

    if (heroTitle) {
        heroTitle.textContent = data.site.title;
    }

    if (heroSubtitle) {
        heroSubtitle.textContent = data.site.subtitle;
    }

    if (actionLink) {
        actionLink.textContent = data.site.actionLabel;
        actionLink.href = data.site.actionUrl;
    }

    if (bannerArea) {
        bannerArea.innerHTML = data.banners.slice(0, 3).map(bannerCard).join('');
    }

    if (featuredArea) {
        featuredArea.innerHTML = data.featuredProducts.map(productCard).join('');
    }

    if (highlightArea) {
        highlightArea.innerHTML = data.highlights.map((item) => `
            <article class="feature-card fade-in">
                <h3>${escapeHtml(item.title)}</h3>
                <p>${escapeHtml(item.description)}</p>
            </article>
        `).join('');
    }
}

async function loadProductsPage() {
    const list = document.querySelector('[data-product-list]');
    const searchInput = document.querySelector('[data-search]');
    const sortSelect = document.querySelector('[data-sort]');
    const countLabel = document.querySelector('[data-count]');

    async function renderProducts() {
        const params = new URLSearchParams();
        const query = searchInput?.value.trim();
        const sort = sortSelect?.value;

        if (query) {
            params.set('q', query);
        }

        if (sort) {
            params.set('sort', sort);
        }

        const response = await fetch(`${apiBase}/products.php?${params.toString()}`);
        const data = await response.json();

        if (countLabel) {
            countLabel.textContent = `共 ${data.meta.total} 項商品`;
        }

        if (!data.items.length) {
            list.innerHTML = '<div class="empty-state">目前沒有符合條件的商品。</div>';
            return;
        }

        list.innerHTML = data.items.map(productCard).join('');
    }

    searchInput?.addEventListener('input', () => {
        window.clearTimeout(searchInput._timer);
        searchInput._timer = window.setTimeout(renderProducts, 200);
    });

    sortSelect?.addEventListener('change', renderProducts);
    await renderProducts();
}

document.addEventListener('DOMContentLoaded', () => {
    const page = document.body.dataset.page;

    if (page === 'home') {
        loadHomePage().catch((error) => console.error(error));
    }

    if (page === 'products') {
        loadProductsPage().catch((error) => console.error(error));
    }
});