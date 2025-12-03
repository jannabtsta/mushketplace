<script setup>
import { useRouter } from 'vue-router';

const router = useRouter();

const navigateTo = (routeName) => {
    router.push({ name: routeName });
};

const cards = [
    {
        title: 'Active Orders',
        description: 'View and manage your deliveries',
        routeName: 'riderActiveOrders',
        color: 'bg-purple-500',
        icon: 'pi pi-flag'
    },
    {
        title: 'Order History',
        description: 'See your completed deliveries',
        routeName: 'riderOrderHistory',
        color: 'bg-orange-500',
        icon: 'pi pi-history'
    }
];
</script>

<template>
    <div class="p-6">
        <h1 class="text-2xl font-bold mb-6">Rider Dashboard</h1>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            <div
                v-for="card in cards"
                :key="card.title"
                @click="navigateTo(card.routeName)"
                class="p-6 rounded-lg text-white shadow-lg cursor-pointer transition-transform transform hover:scale-105"
                :class="card.color"
            >
                <div class="flex items-center mb-2">
                    <i :class="[card.icon, 'text-2xl mr-3']"></i>
                    <h2 class="text-xl font-bold">{{ card.title }}</h2>
                </div>
                <p class="text-sm">{{ card.description }}</p>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* Add any additional styling if needed */
</style>
