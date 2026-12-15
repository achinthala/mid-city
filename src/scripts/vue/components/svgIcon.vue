<template>
    
    <img
        v-if="icon == 'add-list'"
        svg-inline
        :src="'@/images/icons/add-list.svg'"
    />
    <img
        v-else-if="icon == 'calendar'"
        svg-inline
        :src="'@/images/icons/calendar.svg'"
    />
    <img
        v-else-if="icon == 'cart'"
        svg-inline
        :src="'@/images/icons/cart.svg'"
    />
    <img
        v-else-if="icon == 'check'"
        svg-inline
        :src="'@/images/icons/check.svg'"
    />
    <img
        v-else-if="icon == 'checkmark'"
        svg-inline
        :src="'@/images/icons/checkmark.svg'"
    />
    <img
        v-else-if="icon == 'clipboard'"
        svg-inline
        :src="'@/images/icons/clipboard.svg'"
    />
    <img
        v-else-if="icon == 'clock'"
        svg-inline
        :src="'@/images/icons/clock.svg'"
    />
    <img
        v-else-if="icon == 'dashboard'"
        svg-inline
        :src="'@/images/icons/dashboard.svg'"
    />
    <img
        v-else-if="icon == 'dialpad'"
        svg-inline
        :src="'@/images/icons/dialpad.svg'"
    />
    <img
        v-else-if="icon == 'document'"
        svg-inline
        :src="'@/images/icons/document.svg'"
    />
    <img
        v-else-if="icon == 'house'"
        svg-inline
        :src="'@/images/icons/house.svg'"
    />
    <img
        v-else-if="icon == 'info'"
        svg-inline
        :src="'@/images/icons/info.svg'"
    />
    <img
        v-else-if="icon == 'order-history'"
        svg-inline
        :src="'@/images/icons/order-history.svg'"
    />
    <img
        v-else-if="icon == 'phone'"
        svg-inline
        :src="'@/images/icons/phone.svg'"
    />
    <img
        v-else-if="icon == 'power'"
        svg-inline
        :src="'@/images/icons/power.svg'"
    />
    <img
        v-else-if="icon == 'question'"
        svg-inline
        :src="'@/images/icons/question.svg'"
    />
    <img
        v-else-if="icon == 'return'"
        svg-inline
        :src="'@/images/icons/return.svg'"
    />
    <img
        v-else-if="icon == 'shopping-bag'"
        svg-inline
        :src="'@/images/icons/shopping-bag.svg'"
    />
    <img
        v-else-if="icon == 'shower'"
        svg-inline
        :src="'@/images/icons/shower.svg'"
    />
    <img
        v-else-if="icon == 'user-2'"
        svg-inline
        :src="'@/images/icons/user-2.svg'"
    />
    <img
        v-else-if="icon == 'user'"
        svg-inline
        :src="'@/images/icons/user.svg'"
    />
    <img
        v-else-if="icon == 'valve'"
        svg-inline
        :src="'@/images/icons/valve.svg'"
    />
    <img
        v-else
        svg-inline
        :src="'@/images/icons/x-symbol.svg'"
    />
</template>

<script>
export default {
    props: {
        icon: String
    }
}
</script>