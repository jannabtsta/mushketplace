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

const payment = ref(false);
</script>

<template>
    <div>
        <div class="card">
            <div class="font-semibold text-xl">My Orders</div>
            <DataTable :value="products" stripedRows tableStyle="min-width: 50rem">
                <Column field="id" header="Stock ID"></Column>
                <Column field="qty" header="Quantity (kg)"></Column>
                <Column field="timestamp" header="Place At"></Column>
                <Column field="status" header="Status"></Column>
                <Column field="rider_id" header="Rider's Info"></Column>
                <Column field="rate" header="Rate"></Column>
                <Column field="note" header="Note"></Column>
            </DataTable>
        </div>

    </div>

    <div class="flex justify-between items-center mt-4">
        <Button as="a" label="Back to Dashboard" href="orderpost" />
    </div>
</template>
