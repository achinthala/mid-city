<template>
    <div class="o-store-locator-app" ref="root">
        <h2 class="h5 u-mb-xs">Store Locator</h2>
        <div class="o-store-locator-app__layout">
            <div class="o-store-locator-app__col">
                <div class="o-store-locator-app__search">
                    <input @keyup.enter="searchLocations" v-model="locationSearch" name="zip" placeholder="Search by Zip Code">
                    <button @click="searchLocations" class="o-btn o-btn--corners">
                        <div v-if="isLoading" style="margin: -5px;">
                            <Loading />
                        </div>
                        <template v-else-if="locationSearch || isReset">Find Stores</template>
                        <template v-else>Reset</template>
                    </button>
                </div>
                <div class="o-store-locator-app__results" ref="searchResults">
                    <div v-if="searchResults.length" class="o-modules o-modules--xs">
                        <div
                            v-for="store, storeIndex in searchResults"
                            v-bind:key="`store_${storeIndex}`"
                            class="o-modules__block"
                        >
                            <div
                                :id="storeMarker(store)"
                                class="o-callout o-callout--sm o-theme--gray"
                                @mouseenter="hoverStore(store)"
                                @mouseleave="leaveHoverStore(store)"
                            >
                                <h3 @click="centerStore(store)" class="h5" style="cursor: pointer;">Mid-City-Supply - {{ store.title }}</h3>
                                <div class="o-store-details">
                                    <div class="o-store-details__detail u-mb-xs">
                                        <img svg-inline src="@/images/icons/geo-pin.svg" />
                                        <a
                                            class="o-link"
                                            :href="`https://www.google.com/maps/dir/?api=1&destination=${ store.address }`"
                                            target="_blank"
                                        >{{ store.address }}</a>
                                    </div>
                                    <div class="o-store-details__detail u-mb-xs">
                                        <img svg-inline src="@/images/icons/phone.svg" />
                                        <a
                                            class="o-link"
                                            :href="`tel:${ store.phone?.replaceAll(/[^0-9]/g, '') }`"
                                        >
                                            <span>{{ store.phone }}</span>
                                        </a>
                                    </div>
                                    <div class="o-store-details__detail u-mb-xs" v-if="store.distance">
                                        <img svg-inline src="@/images/icons/distance.svg" />
                                        <span>{{ store.distance.toFixed(2) }} Miles</span>
                                    </div>
                                    <div class="o-store-details__detail u-mb-none">
                                        <img svg-inline src="@/images/icons/clock.svg" />
                                        <div>
                                            <p><strong v-if="store.showroom_hours">Warehouse: </strong>{{store.hours}}</p>
                                            <p v-if="store.showroom_hours"><strong>Showroom:</strong> {{ store.showroom_hours }}</p>
                                        </div>
                                    </div>
                                    <div class="o-theme--white u-p-xs u-mt-xs u-hide-tablet-lg-down" v-if="store.manager">
                                        <p class="u-mb-xs">
                                            <strong>Manager:</strong> {{ store.manager.name }}
                                        </p>
                                        <ul>
                                            <li v-if="store.manager.phone">
                                                <a
                                                    class="o-link"
                                                    :href="`tel:${ store.manager.phone.replaceAll( /[^0-9]/g, '') }`"
                                                >{{ store.manager.phone }}</a>
                                            </li>
                                            <li v-if="store.manager.email">
                                                <a
                                                    class="o-link"
                                                    :href="`email:${ store.manager.email }`"
                                                >{{ store.manager.email }}</a>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-else>
                        <p class="o-store-locator-app__noResults">Sorry, we could not find any stores near your location. <span @click="resetMap">CLICK HERE</span> to clear your search and see all of our locations</p>
                    </div>
                </div>
            </div>
            <div class="o-store-locator-app__col">
                <div class="o-store-locator-app__map" ref="mapContainer"></div>
            </div>
        </div>
    </div>
</template>

<script>
    import Loading from './Loading.vue';
    import mapStyle from 'helpers/mapStyle';
    import axios from 'axios';

    export default {
        props: {
            mapId: String,
            stores: {
                type: Array,
                default() {
                    return [];
                }
            },
        },
        data() {
            return {
                apiBaseURL: `/api/locations`,
                style: mapStyle,
                map: null,
                searchResults: [],
                selectedStore: null,
                settings: {
                    searchResultZoom: 9,
                    mapIcon: '/assets/images/icons/pin-red.svg',
                    mapIconHover: '/assets/images/icons/pin-green.svg',
                },

                locationSearch: "",
                isLoading: false,
                isReset: true,
            }
        },
        created() {
            this.searchResults = [...this.stores];

            // generate map
            const options = {
                id: 'stores',
            };

            const map = googleMaps.map([], options);
            this.map = map;


            map.styles(mapStyle);
            this.stores.forEach((store) => {
                map.markers([store.location], {
                    id: this.storeMarker(store),
                    markerOptions: {
                        title: store.title,
                        icon: this.settings.mapIcon,
                    },
                    markerClick: () => {
                        this.markerClick(store);
                    },
                    // infoWindowOptions: {
                    //     content: store.title,
                    //     maxWidth: 200,
                    // }
                });
            });
            // map.setMarkerIcon('*', this.settings.mapIcon);
            
        },
        mounted() {

            // mount map
            const el = this.map.tag();
            this.$refs.mapContainer?.appendChild(el);
        },

        methods: {
            storeMarker(store) {
                return `store-${store.id}`;
            },

            centerStore(store) {
                if (this.map.getZoom() != this.settings.searchResultZoom) {
                    this.map.zoom(this.settings.searchResultZoom);
                }

                this.map.panToMarker(this.storeMarker(store));

            },

            scrollResultsToStore(store) {
                const el = this.$refs.root.querySelector(`#${this.storeMarker(store)}`);
                if (!el) return;

                this.selectedStore?.classList.remove('active');
                this.selectedStore = el;
                el.classList.add('active');
                const parent = this.$refs.searchResults;
                parent.scrollTop = el.offsetTop - parent.offsetTop;

            },

            hoverStore(store) {
                const markerID = this.storeMarker(store);
                this.map.setMarkerIcon(markerID, this.settings.mapIconHover);
            },

            leaveHoverStore(store) {
                const markerID = this.storeMarker(store);
                this.map.setMarkerIcon(markerID, this.settings.mapIcon);
            },

            markerClick(store) {
                this.centerStore(store);
                this.scrollResultsToStore(store);
                // this.map.closeInfoWindow(this.storeMarker(store));
            },

            async searchLocations() {
                try {
                    this.isLoading = true;

                    if (!this.locationSearch) {
                        this.resetMap();
                    } else {
                        const {data} = await axios.get(`${this.apiBaseURL}?near=${this.locationSearch}`);
                        this.searchResults = [...data];
                        this.isReset = false;
                        this.$refs.searchResults.scrollTop = 0;
                        this.selectedStore = null;

                        if (data.length) {
                            this.centerStore(this.searchResults[0]);
                            this.setVisibleStores(this.searchResults);
                        }
                        
                    }

                } catch(err) {
                    console.error(err);
                } finally {
                    this.isLoading = false;
                }

            },

            resetMap() {
                this.locationSearch = "";
                this.searchResults = [...this.stores];
                this.setVisibleStores(this.stores);
                this.map.fit();
                this.isReset = true;
            },

            setVisibleStores(showStores) {
                this.stores.forEach(store => {
                    const marker = this.map.getMarker(this.storeMarker(store));
                    if (showStores.find(res => res.id == store.id)) {
                        marker.setVisible(true);
                    } else {
                        marker.setVisible(false);
                    }
                });
            }
        },
        components: {
            Loading
        }
    }
</script>