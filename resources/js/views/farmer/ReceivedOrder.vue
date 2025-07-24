<script setup>
import { ref, onMounted } from 'vue';
import { ProductService } from '@/service/ProductService';
import { useToast } from 'primevue/usetoast';

import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Button from 'primevue/button';

const products = ref([]);
const toast = useToast();

onMounted(() => {
    ProductService.getProducts().then((data) => {
        products.value = data;
    });
});

function requestPickup(orderId) {
    toast.add({
        severity: 'info',
        summary: 'Pickup Requested',
        detail: `You have requested pickup for Order #${orderId}`,
        life: 3000
    });

    // Here you could trigger an API call instead:
    // pickupService.request(orderId).then(...);
}
</script>

<template>
    <div class="min-h-screen bg-surface-50 dark:bg-surface-950 p-6">
        <div class="max-w-6xl mx-auto bg-white dark:bg-surface-900 card shadow-md p-6 rounded-lg">
            <h2 class="text-2xl font-semibold mb-6 text-surface-900 dark:text-surface-0">My Orders</h2>

            <DataTable :value="products" stripedRows responsiveLayout="scroll" tableStyle="min-width: 50rem">
                <Column field="id" header="Order ID" />
                <Column field="qty" header="Quantity (kg)" />
                <Column field="status" header="Status" />
                <Column field="rider_id" header="Rider's ID" />

                <Column header="Action">
                    <template #body="slotProps">
                        <Button label="Request to Pickup" icon="pi pi-truck" size="small" severity="success" @click="requestPickup(slotProps.data.id)" />
                    </template>
                </Column>

                <Column field="rate" header="Rate" />
                <Column field="note" header="Note" />
            </DataTable>

            <div class="flex justify-end mt-6">
                <Button label="Back to Dashboard" icon="pi pi-arrow-left" iconPos="left" class="w-full sm:w-auto" href="/preorder" />
            </div>
        </div>
    </div>
</template>
