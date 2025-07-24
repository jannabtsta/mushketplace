<script setup>
import { ref } from 'vue';
import Button from 'primevue/button';

const orders = ref([
    { id: 1, kg: 10, inputValue: '' },
    { id: 2, kg: 10, inputValue: '' }
]);

function submitOrder(order) {
    alert(`Submitted for Order #${order.id}: ${order.inputValue} kg`);
}
</script>

<template>
    <div class="card">
        <div class="p-6">
            <h2 class="text-center text-xl font-bold mb-6">Orders for Today</h2>

            <div v-for="order in orders" :key="order.id" class="bg-[#5E936C] text-white p-6 mb-6 rounded shadow">
                <div class="text-lg font-semibold mb-3">Order #{{ order.id }}: {{ order.kg }} kg</div>

                <!-- Consumer Information placeholder -->
                <div class="text-lg font-semibold mb-3">
                    Consumer {{ order.id }}:
                    <!-- Insert consumer details here -->
                </div>

                <input type="number" v-model="order.inputValue" placeholder="Enter quantity" class="w-full p-2 rounded text-black" />

                <button class="mt-3 bg-black text-white px-4 py-2 rounded" @click="submitOrder(order)">Post to Farmers</button>
            </div>
        </div>

        <div class="flex justify-between items-center mt-4">
            <Button as="a" label="Check Farmer Received Orders" href="farmerorderpost" raised />
        </div>
    </div>
</template>
