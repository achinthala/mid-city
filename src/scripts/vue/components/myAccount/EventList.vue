<template>
    <div
        v-if="events?.length"
        class="o-grid"
        :data-cols="columns"
        style="--grid-col-gap: 10px; --grid-row-gap: 10px;"
    >
        <div
            v-for="event in events"
            class="o-callout o-callout--xs o-callout--rad o-theme--gray"
            style="box-shadow: 0px 0px 1px 0px rgba(0, 0, 0, 0.25);"
        >
            <div
                class="c-event-listing"
                :style="getStyle(event)"
            >
                <div class="c-event-listing__date">
                    <span>{{ getDate(event.start).month }}</span>
                    <span>{{ getDate(event.start).day }}</span>
                </div>
                <div class="c-event-listing__content">
                    <a class="c-event-listing__title" :href="getEventLink(event)" :target="!!event.registrationLink ? '_blank' : null"><strong>{{ event.title }}</strong></a>
                    <!-- <div v-html="event.eventDescription"></div> -->
                    <p v-if="event.storeSelector?.[0]"><strong>{{ event.storeSelector[0].title }}</strong></p>
                    <p v-else><strong>{{ getShortAddress(event) }}</strong></p>
                    <p><em>{{ getEventTime(event) }}</em></p>
                </div>
            </div>
        </div>
    </div>
    <div v-else>
        <p><em>{{ noEventsMessage }}</em></p>
    </div>
</template>

<script>

export default {
    components: {

    },
    props: {
        csrf: Object,
        events: Array,
        calendarStyle: Object,
        columns: {
            type: Number,
            required: false,
            default: 2
        }
    },
    data() {
        return {
            noEventsMessage: "There are no upcoming events."
        }
    },
    created() {
        // console.log('EventList created with props:', {
        //     events: this.events,
        //     calendarStyle: this.calendarStyle,
        //     columns: this.columns
        // });
        // console.log(this.events);
    },
    methods: {
        getEventLink(event) {
            return event.registrationLink;

            // use this line when we support direct event urls
            // return event.registrationLink ?? event.url;
        },
        getDate(str) {            
            const date = this.createDateAsUTC( new Date(str) );

            // Get the components of the date
            const month = date.toLocaleDateString('default', { month: 'short' });
            const day = String(date.getDate()).padStart(2, '0');

            return {month, day};

        },

        getEventTime(event) {
            if (event.allDay && !event.multiDay) return;

            const startDate = this.createDateAsUTC( new Date(event.start) );
            const endDate = this.createDateAsUTC( new Date(event.end) );

            if (event.multiDay) {
                console.log(startDate.getMonth(), endDate.getMonth());
                // show date range
                const dateStyle = {
                    month: 'short',
                    day: '2-digit'
                };
                let from = startDate.toLocaleDateString('default', dateStyle);
                let to = endDate.toLocaleDateString(
                    'default', startDate.getMonth() == endDate.getMonth() ? {
                        day: '2-digit'
                    } : dateStyle
                );
                return `${from} - ${to}`;
            } else {
                // show time
                let from = startDate.toLocaleDateString('default', {hour: '2-digit', minute: '2-digit'}).split(', ').pop();
                let to = endDate.toLocaleDateString('default', {hour: '2-digit', minute: '2-digit'}).split(', ').pop();
                return `${from} - ${to}`;
            }

            
        },

        getStyle(event) {
            const style = {
                "--event-color": event.backgroundColor ?? event.calendar?.color ?? this.calendarStyle?.color ?? '#000000',
                "--event-color-bg": '#ffffff',
                // "--event-color-light": event.calendarSettings?.lighterColor ?? this.calendarStyle?.lighterColor,
            };

            return Object.keys(style).map(key => `${key}:${style[key]};`).join("");
        },

        getShortAddress(event) {
            const address = event.address;
            if (!event.address) return;

            if (address.city && address.state) {
                return `${address.city}, ${address.state}`;
            } else {
                return address.formatted;
            }
        },

        createDateAsUTC(date) {
            return new Date(date.getUTCFullYear(), date.getUTCMonth(), date.getUTCDate(), date.getUTCHours(), date.getUTCMinutes(), date.getUTCSeconds());
        }
    }

}
</script>