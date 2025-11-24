<script setup>
import { ref, onMounted } from 'vue';
import { ProductService } from '@/service/ProductService';
import { useToast } from 'primevue/usetoast';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const toast = useToast();
const submitting = ref(false);

const products = ref(null);
const payment = ref(false);

const orders = ref([
    { id: 1, kg: 10, inputValue: '' },
    { id: 2, kg: 15, inputValue: '' }
]);

function submitOrder(order) {
    if (!order.inputValue || order.inputValue <= 0) {
        toast.add({ severity: 'warn', summary: 'Invalid Input', detail: 'Please enter a valid quantity.', life: 3000 });
        return;
    }
    submitting.value = true;
    setTimeout(() => { submitting.value = false; }, 700); // fake brief processing
    toast.add({
        severity: 'success',
        summary: `Order #${order.id} Submitted`,
        detail: `${order.inputValue} kg entered.`,
        life: 3000
    });
}

onMounted(() => {
    ProductService.getProducts().then((data) => (products.value = data));
});
</script>

<template>
    <div class="min-h-screen bg-surface-50 dark:bg-surface-950 p-6">
        <div class="max-w-3xl mx-auto bg-white dark:bg-surface-900 p-6 rounded-lg shadow-md">
            <h2 class="text-center text-2xl font-bold text-surface-900 dark:text-surface-0 mb-8">Orders for Today</h2>

            <div v-for="(order, index) in orders" :key="order.id" class="bg-[#5E936C] text-white p-6 mb-6 rounded-md shadow-sm">
                <div class="text-lg font-semibold mb-3">Order #{{ order.id }} — {{ order.kg }} kg</div>

                <input type="number" v-model="order.inputValue" placeholder="Enter quantity" class="w-full p-2 rounded text-black mb-3" />

                <Button label="Submit" icon="pi pi-check" class="bg-black border-none" @click="submitOrder(order)" />
            </div>

            <div class="flex justify-end mt-6">
                <Button as="a" label="Check Order History" icon="pi pi-clock" iconPos="left" class="w-full sm:w-auto" href="farmerorderhistory" raised />
            </div>
            <div class="flex justify-end mt-6">
                <Button as="a" label="Check Confirmed Orders" icon="pi pi-check" iconPos="left" class="w-full sm:w-auto" href="receivedorder" raised />
            </div>
        </div>
    </div>
</template>

<Dialog v-model:visible="submitting" modal :closable="false" header="Submitting">
  <div class="flex justify-center p-6">
    <ProgressSpinner strokeWidth="4" style="width:44px;height:44px" />
  </div>
</Dialog>

<style scoped></style>
