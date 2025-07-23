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
                <Column field="id" header="Order ID"></Column>
                <Column field="id" header="Consumer"></Column>
                <Column field="id" header="Farmer"></Column>
                <Column field="qty" header="Quantity (kg)"></Column>
                <Column field="status" header="Status"></Column>
                <Column field="rider_id" header="Rider's ID"></Column>
                <Column header="Action"></Column> /* Should have a button for Status wheter its already packed, or delivery*/
                <Column field="rate" header="Rate"></Column>
                <Column field="note" header="Note"></Column>
            </DataTable>
        </div>
    </div>

    <div class="flex justify-between items-center mt-4">
        <Button as="a" label="Back to Dashboard" href="preorder" />
    </div>
</template>
