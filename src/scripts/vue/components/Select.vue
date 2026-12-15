<template>

    <div
        ref="container"
        class="o-select"
        tabindex="0"
        :class="class"
        v-bind:class="{
            open,
            disabled,
        }"
        @click="toggleSelect"
        @keydown="_keyPress"
        @keyup.enter="toggleSelect"
        @keydown.tab="this.open = false;"
        @keydown.down.prevent="_focusFirst"
        @keydown.escape="this.open = false; $refs.container.focus(); clearKeySearch();"
        @focus="clearKeySearch"
    >
        <div v-if="selectedOption?.shortLabel" class="o-select__short-label">{{ selectedOption.shortLabel }}</div>
        <div class="o-select__label">{{ renderedLabel }}</div>
        <div class="o-select__arrow">
            <img svg-inline src="@/images/icons/down-chevron.svg" />
        </div>
        <div class="o-select__options" ref="dropdown">
            <button
                v-if="this.useEmptyOption"
                tabindex="-1"
                class="o-select__option"
                type="button"
                @click.stop="selectOption(emptyOption)"
                @keydown.enter.prevent
                @keyup.enter.stop="selectOption(emptyOption, true)"
                @keydown.down.prevent.stop="_focusNext"
                @keydown.up.prevent.stop="_focusPrev"
            >
                {{ emptyOption.label }}
            </button>
            <button
                v-for="(option, index) in options"
                tabindex="-1"
                v-bind:key="option.value"
                class="o-select__option"
                type="button"
                v-bind:class="{
                    selected: isSelected(option)
                }"
                :data-value="_optionDataValue(option) ?? index"
                @click.stop="selectOption(option)"
                @keydown.enter.prevent
                @keyup.enter.stop="selectOption(option, true)"
                @keydown.down.prevent.stop="_focusNext"
                @keydown.up.prevent.stop="_focusPrev"
            >
                {{ option.label ?? option.value ?? index }}
            </button>
        </div>
    </div>

</template>

<script>
    export default {
        props: {
            class: String,
            label: String,
            options: Array,
            disabled: {
                type: Boolean,
                default: false,
            },
            value: {
                type: null,
                required: false,
                default: null,
            },
            keyForSelectedValue: {
                type: String,
                required: false,
                default: null
            },
            keepSelection: {
                type: Boolean,
                required: false,
                default: true,
            },
            useEmptyOption: {
                type: Boolean,
                required: false,
                default: false,
            },
            emptyOptionLabel: {
                type: String,
                required: false,
                default: "None",
            },
            allowNone: {
                type: Boolean,
                required: false,
                default: false
            },
            noneSelectedLabel: {
                type: String,
                required: false,
                default: ""
            },
            typeToSelect: {
                type: Boolean,
                required: false,
                default: false
            }
        },
        data() {
            return {
                open: false,
                selectedValue: null,
                keySearch: '',
            }
        },
        computed: {
            selectedOption() {
                if (this.keyForSelectedValue && typeof this.selectedValue == 'object') {
                    return this.options.find(option => option.value?.[this.keyForSelectedValue] == this.selectedValue?.[this.keyForSelectedValue]);
                } else {
                    return this.options.find(option => option.value == this.selectedValue)
                }
            },

            renderedLabel() {
                return this.label ?? this.selectedOption?.label ?? this.selectedOption?.value ?? this.noneSelectedLabel;
            },

            emptyOption() {
                return {
                    value: null,
                    label: this.emptyOptionLabel
                }
            },
        },
        watch: {
            value(val, prev) {
                this.selectedValue = val;
            },
            options: {
                handler(val, prev) {
                    this._setMinWidth();
                },
                deep: true,
            },
            disabled(val) {
                if (val) this.open = false;
            },
        },
        created() {
            this.selectedValue = this.value;

            if (!this.allowNone && !this.value) {
                this.selectedValue = this.options.find(o => o.default)?.value ?? this.options[0]?.value;
                this.$emit("update:value", this.selectedValue);
            }

            // Click outside - close dropdown
            window.addEventListener('click', (e) => {
                if (this.open && !this.$refs.container.contains(e.target)) {
                    this.open = false;
                }
            });
        },
        mounted() {
            this._setMinWidth();
        },
        methods: {
            toggleSelect() {
                if (this.disabled) return;
                this.open = !this.open;
                this.clearKeySearch();

                if (this.open) {
                    this._focusFirst();
                }
            },

            selectOption(option, keepFocus = false) {
                if (!this.keepSelection) {
                    this.$emit("change", option);
                } else if (this.selectedValue != option.value) {
                    this.selectedValue = option.value;
                    this.$emit("update:value", this.selectedValue);
                    this.$emit("change", option);
                }


                this.open = false;
                if (keepFocus) {
                    this.$refs.container.focus();
                }
            },

            clearSelection() {
                this.selectedValue = null;
                this.$emit("change", null);
                this.open = false;
            },

            isSelected(option) {

                if (this.keyForSelectedValue && typeof this.selectedValue == 'object') {
                    return this.selectedValue[this.keyForSelectedValue] === this._optionDataValue(option);
                } else {
                    return this.selectedValue === (option.value ?? option.label);
                }
            },

            setValue(value) {
                this.selectedValue = value;
                this.$forceUpdate();
            },

            clearKeySearch() {
                this.keySearch = '';
            },

            _optionDataValue(option) {

                if (this.keyForSelectedValue && typeof option.value == 'object') {
                    return option.value[this.keyForSelectedValue] ?? option.label ?? null;
                } else {
                    return option.value ?? option.label ?? null;
                }
            },

            _setMinWidth() {
                const container = this.$refs.container;
                const dropdown = this.$refs.dropdown;

                container.style.removeProperty('min-width');
                this.$forceUpdate();
                this.$nextTick(() => {
                    container.style.minWidth = (dropdown.offsetWidth + 8) + 'px';
                });
            },

            _focusFirst() {
                if (!this.open) this.open = true;

                this.$nextTick(() => {
                    const next = this.selectedOption ?
                        this.$refs.container.querySelector(`button[data-value="${this._optionDataValue(this.selectedOption)}"]`) :
                        this.$refs.container.querySelector('button');
                    if (!next) return;
    
                    next.focus();
                });

            },

            _focusNext(e) {
                // clear key search string (not always used)
                this.keySearch = '';

                const next = e.target.nextSibling;
                if (!next) return;

                next.focus();
            },

            _focusPrev(e) {
                // clear key search string (not always used)
                this.keySearch = '';

                let prev = e.target.previousSibling;
                if (!prev || prev.type != 'button') {
                    prev = this.$refs.container;
                    this.open = false;
                }
                
                prev.focus();
            },

            _keyPress(e) {
                if (!this.typeToSelect) return;

                if (e.which >= 65 && e.which <= 90) {
                    //code is a letter
                    this._searchLetter(e.key);
                }
            },

            _searchLetter(key) {
                this.open = true;

                // check if letter is the same - if so, cyle through
                if (key == this.keySearch) {
                    const currentEl = document.activeElement;
                    if (currentEl.classList.contains('o-select__option') && currentEl.nextElementSibling.innerText?.toLowerCase().startsWith(key)) {
                        currentEl.nextElementSibling.focus();
                        return;
                    }
                }

                this.keySearch += key;
                
                let found = this.options?.find(o => (o.label ?? o.value)?.toLowerCase().startsWith(this.keySearch.toLowerCase()));

                if (!found && this.keySearch.length > 1) {
                    this.keySearch = this.keySearch.slice(-1);
                    found = this.options?.find(o => (o.label ?? o.value)?.toLowerCase().startsWith(this.keySearch.toLowerCase()));
                }

                if (!found) return;

                this.$nextTick( _ => {
                    this._selectOptionByValue(this._optionDataValue(found));                
                });
            },

            _selectOptionByValue(value) {
                const el = this.$refs.dropdown.querySelector(`button[data-value="${value}"]`);
                el.focus();
            }
        }
    }
</script>