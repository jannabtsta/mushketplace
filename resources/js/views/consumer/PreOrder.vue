<script setup>
import { ProductService } from '@/service/ProductService';
import { FilterMatchMode } from '@primevue/core/api';
import { useToast } from 'primevue/usetoast';
import { onMounted, ref } from 'vue';

import Dialog from 'primevue/dialog';

onMounted(() => {
    ProductService.getProducts().then((data) => (products.value = data));
});

const payment = ref(false);
</script>

<template>
    <div>
        <div class="card">
            <div class="font-semibold text-xl">Quantity to Order (kg)</div>
            <InputNumber v-model="inputNumberValue" showButtons mode="decimal"></InputNumber>
            <div class="flex justify-between items-center mt-4"><Button label="Proceed to Payment" @click="payment = true" raised /></div>
            <div class="flex justify-between items-center mt-4"><Button as="a" label="Check my Orders" href="myorders" raised /></div>
        </div>

        <Dialog v-model:visible="payment" modal header="Payment" :style="{ width: '25rem' }"> </Dialog>
    </div>
</template>
