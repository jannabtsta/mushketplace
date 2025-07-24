<script setup>
import { ref, onMounted } from 'vue';
import { ProductService } from '@/service/ProductService';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import Button from 'primevue/button';
import { useToast } from 'primevue/usetoast';

const products = ref([]);
const inputNumberValue = ref(null);
const payment = ref(false);

onMounted(() => {
    ProductService.getProducts().then((data) => (products.value = data));
});
</script>

<template>
    <div class="p-6 max-w-md mx-auto">
        <div class="card shadow-md p-6 rounded-lg bg-white dark:bg-surface-900">
            <h2 class="font-semibold text-xl mb-4 text-surface-900 dark:text-surface-0">Quantity to Order (kg)</h2>

            <InputNumber v-model="inputNumberValue" showButtons mode="decimal" class="w-full mb-6" inputClass="w-full" />

            <div class="flex flex-col gap-4">
                <Button label="Proceed to Payment" @click="payment = true" raised class="w-full" />
                <Button as="a" label="Check my Orders" href="myorders" raised class="w-full" />
            </div>
        </div>

        <Dialog v-model:visible="payment" modal header="Payment" :style="{ width: '25rem' }">
            <!-- Dialog content goes here -->
            <p class="text-sm text-surface-700 dark:text-surface-200">Payment functionality coming soon.</p>
        </Dialog>
    </div>
</template>

<style scoped>
</style>
