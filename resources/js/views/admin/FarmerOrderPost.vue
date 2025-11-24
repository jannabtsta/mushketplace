<script setup>
import { ref, onMounted } from 'vue';
import { ProductService } from '@/service/ProductService';
import { useToast } from 'primevue/usetoast';

import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const orders = ref([
    { id: 1, kg: 10, inputValue: '' },
    { id: 2, kg: 10, inputValue: '' }
]);

const payment = ref(false);
const confirming = ref(false);
const toast = useToast();

function submitOrder(order) {
    confirming.value = true;
    setTimeout(()=> { confirming.value = false; }, 800);
    toast.add({
        severity: 'success',
        summary: 'Order Confirmed',
        detail: `Order #${order.id} confirmed with ${order.inputValue || order.kg} kg.`,
        life: 3000
    });
    // You can trigger API calls here
}

onMounted(() => {
    ProductService.getProducts().then((data) => {
        // Optionally handle products data if needed
    });
});
</script>

<template>
    <div class="min-h-screen bg-surface-50 dark:bg-surface-950 p-6">
        <div class="max-w-4xl mx-auto card bg-white dark:bg-surface-900 p-6 rounded-lg shadow-md">
            <h2 class="text-center text-4xl font-bold mb-8 text-surface-900 dark:text-surface-0">Orders Received from Farmers</h2>

            <div v-for="order in orders" :key="order.id" class="bg-[#5E936C] text-white p-6 mb-8 rounded-md shadow">
                <div class="text-lg font-semibold mb-3">Order #{{ order.id }}: {{ order.kg }} kg</div>

                <div class="mb-3">
                    <div class="font-semibold">Farmer {{ order.id }}:</div>
                    <div class="ml-4 italic text-sm">[Farmer info goes here]</div>
                </div>

                <div class="mb-3">
                    <div class="font-semibold">Consumer {{ order.id }}:</div>
                    <div class="ml-4 italic text-sm">[Consumer info goes here]</div>
                </div>

                <div class="flex gap-4 mt-4 flex-wrap">
                    <Button label="Confirm" severity="success" @click="submitOrder(order)" />
                    <Button label="Proceed to Payment" raised @click="payment = true" severity="primary" />
                </div>
            </div>

            <div class="flex justify-end mt-6">
                <Button label="Check Orders" raised as="a" href="adminorderstatus" severity="secondary" />
            </div>
        </div>

        <Dialog v-model:visible="payment" modal header="Payment" :style="{ width: '25rem' }">
            <!-- Payment form or content here -->
        </Dialog>

        <Dialog v-model:visible="confirming" modal :closable="false" header="Processing">
          <div class="flex justify-center p-6">
            <ProgressSpinner strokeWidth="4" style="width:46px;height:46px" />
          </div>
        </Dialog>
    </div>
</template>
