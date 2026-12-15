import { getProductPriceAndQty, login } from 'eclipse';

export default function (root = document) {

    const branchAvailabilityModules = root.querySelectorAll('[data-product-id]');

    branchAvailabilityModules.forEach(el => {
        new ProductInfo(el);
    })

}

class ProductInfo {
    constructor(root) {
        if (!root) return;

        this.root = root;
        this.productId = root.dataset.productId; if (!this.productId) return;

        this.qtyNodes = root.querySelectorAll('[data-warehouse-id], [data-product-qty-total]');
        this.priceNodes = root.querySelectorAll('[data-product-price]');
        if (!this.qtyNodes.length && !this.priceNodes.length) return;

        this.init();
    }

    init() {
        this.getProductData();
    }

    async getProductData() {

        try {

            // Set Loading States
            this.priceNodes.forEach(node => {
                this.setPriceLoading(node);
            });

            const data = await getProductPriceAndQty(this.productId);

            if (!data) throw new Error('Could not load product data');
            // log message about needing to log in?
                
            // Set Quantities
            this.qtyNodes.forEach(node => {
                const warehouseId = node.dataset.warehouseId;
                if (warehouseId) {
                    node.innerText = data.branches[warehouseId]?.qty ?? 0;
                } else if ("productQtyTotal" in node.dataset) {
                    node.innerText = data.total;
                }
            });

            // Set Price
            this.priceNodes.forEach(node => {
                node.innerText = data.priceString;
            })


        } catch (err) {
            this.priceNodes.forEach(node => {
                this.setPriceUnavailable(node);
            });
        }

    }

    // LOADING STATES
    setPriceLoading(node) {
        node.innerHTML = `
            <div style="display: flex; align-items: center;">
                <h4 class="c-add-to-cart-block__loadingPrice u-mr-xxs">Loading price </h4>
                <div class="o-loading-ellipse" style="--icon-size: 20px;">
                    <div></div>
                    <div></div>
                    <div></div>
                    <div></div>
                </div>
            </div>
        `;
    }

    // UNAVAILABLE STATES
    setPriceUnavailable(node) {
        node.innerText = "Price Unavailable";
    }
}