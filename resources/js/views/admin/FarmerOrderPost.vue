<script setup>
import { ProductService } from '@/service/ProductService';
import { FilterMatchMode } from '@primevue/core/api';
import { useToast } from 'primevue/usetoast';
import { onMounted, ref } from 'vue';

import Dialog from 'primevue/dialog';
import Button from 'primevue/button';

onMounted(() => {
    ProductService.getProducts().then((data) => (products.value = data));
});

const orders = ref([
    { id: 1, kg: 10, inputValue: '' },
    { id: 2, kg: 10, inputValue: '' }
]);

function submitOrder(order) {
    alert(`Submitted for Order #${order.id}: ${order.inputValue} kg`);
}

const products = ref(null);
const payment = ref(false);
</script>

<template>
    <div>
        <div class="card">
            <div class="p-6">
                <h2 class="text-center text-xl font-bold mb-6">Orders Received by Farmers</h2>

                <div v-for="(order, index) in orders" :key="order.id" class="bg-[#5E936C] text-white p-6 mb-6 rounded shadow">
                    <div class="text-lg font-semibold mb-3">Order #{{ order.id }}: {{ order.kg }} kg</div>
                    /* Also shows Farmer information */
                    <div class="text-lg font-semibold mb-3">Farmer {{ order.id }}:</div>
                    /* Also shows Consumer information */
                    <div class="text-lg font-semibold mb-3">Consumer {{ order.id }}:</div>

                    <button class="mt-3 bg-black text-white px-4 py-2 rounded" @click="submitOrder(order)">Confirm</button>
                    <div class="flex justify-between items-center mt-4"><Button label="Proceed to Payment" @click="payment = true" raised /></div>
                </div>
            </div>

            <div class="flex justify-between items-center mt-4"><Button as="a" label="Check Orders" href="adminorderstatus" raised /></div>
        </div>

        <Dialog v-model:visible="payment" modal header="Payment" :style="{ width: '25rem' }"> </Dialog>
    </div>
</template>
