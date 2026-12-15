import loadVue from './vue/index';
import sliders from './components/slider';
import dropdowns from './components/dropdown';
import nav from './components/nav';
import productImages from './components/product-images';
import sidebar from './components/sidebar';
import stickyHeader from './components/sticky-header';
import stockTags from './components/stock-tags';


(() => {

    function init() {
        sliders();
        dropdowns();
        nav();
        productImages();
        sidebar();
        
        loadVue();
        stickyHeader();

        stockTags();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            init();
        });
    } else {
        // DOMContentLoaded has already fired
        // Execute your code directly
        // or use a setTimeout if necessary
        init();
    }

})();
