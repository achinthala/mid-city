export default function() {
    const modules = document.querySelectorAll("[data-product-images-app]");

    modules.forEach(el => {
        new ProductImagesApp(el);
    })
}

class ProductImagesApp {
    constructor(root) {
        this.root = root;
        this.selectors = root.querySelectorAll("[data-image-selector]");
        this.featured = root.querySelector("[data-featured-image-container]");
        this.featuredSize = this.featured?.dataset.imageSizes;

        if (!this.featured || !this.selectors.length) return;

        this._activeImage = null;

        this.init();
    }

    init() {
        this.selectImage(this.selectors[0]);
        this.setEventListeners();
    }

    setEventListeners() {
        this.selectors.forEach(el => {
            el.addEventListener('click', e => {
                e.preventDefault();
                this.selectImage(el);
            });
        });
    }

    selectImage(el) {
        if (!el) return;

        // Set active image state, clear others
        this.activeImage = el;

        // Clone image element, adjust sizing
        let image = el.querySelector('img').cloneNode(true);
        image.sizes=this.featuredSize;

        // Attach cloned image to featured image node
        this.featured.innerHTML = "";
        this.featured.appendChild(image);
    }

    // Active Image getters/setters
    get activeImage() {
        return this._activeImage;
    }

    set activeImage(el) {
        if (this.activeImage) {
            this.activeImage?.classList.remove('active');
        }

        if (!el) return;

        el.classList.add('active');
        this._activeImage = el;
    }
}