import http from '../core/http';

export async function getProductQuantity(productId) {

    try {
        const { data } = await http.get('ProductInventoryInquiry', {
            params: {
                ConsiderUserAuthBranch: true,
                ProductID: productId,
            }
        });

        const res = {
            total: data?.totalWarehouseQty,
            branches: {},
        }
        data?.branchAvailableQuantity.forEach(branch => {
            const id = branch.warehouse.replace(/(^\d+)(.+$)/i, '$1');
            const qty = branch.warehouseQty;
            res.branches[id] = {
                name: branch.warehouse.replace(`${id} - `, ""),
                qty
            };
        })

        return res;

    } catch (err) {

    }

}

export async function getProductPriceAndQty(productId) {

    try {
        const { data } = await http.get('ProductInventoryPricingInquiry', {
            params: {
                ConsiderUserAuthBranch: true,
                ProductID: productId,
            }
        });

        if (!data) return null;

        const price = data.unitPrice.value;
        const formattedPrice = parseFloat(price).toLocaleString("en-US", {
            style: "currency",
            currency: "USD"
        });

        const res = {
            total: data.totalWarehouseQty ?? 0,
            price: data.unitPrice.value,
            priceString: `${formattedPrice}/${data.pricingUOM?.toLowerCase()}`,
            branches: {},
        }
        data?.stockInfo.forEach(branch => {
            const id = branch.warehouse.replace(/(^\d+)(.+$)/i, '$1');
            const qty = branch.warehouseQty;
            res.branches[id] = {
                name: branch.warehouse.replace(`${id} - `, ""),
                qty
            };
        })

        return res;

    } catch (err) {

    }

}

