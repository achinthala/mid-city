import chevron from '@/images/icons/down-chevron.svg';
import animateHeight from 'helpers/heightAnimator';

export default function createDropdowns(el = null) {
    const container = el ?? document;
    const roots = container.querySelectorAll('.o-dropdown');

    roots.forEach(root => {
        new Dropdown(root);
    })
}

class Dropdown {
    constructor(root) {
        this.root = root;
        this.startActive = this.root.dataset.initialState == 'active';
        this._isActive = this.startActive;

        this.init();
    }

    init() {
        this.buildDropdownStructure();
        this.setInnerElements();
        this.setEventListeners();
    }

    buildDropdownStructure() {

        //build span element for title based on dataset
        const title = this.root.dataset.title;

        //build inner content
        const innerContent = this.root.innerHTML;

        this.root.innerHTML = `
            <button
                class="o-dropdown__bar"
                aria-expanded="${this.startActive.toString()}"
            >
                <span>${title}</span>
                ${chevron}
            </button>
            <div class="o-dropdown__container">
                <div class="o-dropdown__content">
                    ${innerContent}
                </div>
            </div>
        `;

        // set details based in initial state
        this.root.dataset.state = this.startActive ? "open" : "closed";
    }

    setInnerElements() {
        this.container = this.root.querySelector('.o-dropdown__container');
        this.innerContent = this.root.querySelector('.o-dropdown__content');
        this.button = this.root.querySelector('.o-dropdown__bar');
    }

    setEventListeners() {
        this.button.addEventListener('click', () => {
            this.isActive = !this.isActive;
        });
    }

    get isActive() {
        return this._isActive;
    }

    set isActive(state) {

        //true = open, false = closed
        if (typeof state !== 'boolean') {
            throw 'active state must be of type "Boolean"'
        }

        //set new active state
        this._isActive = state;


        //--- dropdown height animation ---//
        animateHeight(state, {
            container: this.container,
            inner: this.innerContent,
            augment: () => {
                // apply active state to dataset
                this.root.dataset.state = state ? "open" : "closed"
                // apply aria expanded to button
                this.button.ariaExpanded = state ? "true" : "false";
            },
        });
    }
}