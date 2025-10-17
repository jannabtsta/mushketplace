<script setup>
import { ref } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';

const toast = useToast();

const qty = ref('');
const variant = ref('');
const total_sales = ref('');
//const item_id = ref('');
//const farmer_id = ref('');
const loading = ref(false);

const addStock = async () => {
  try {
    loading.value = true;

    const response = await axios.post('http://127.0.0.1:8000/api/stocks', {
      qty: qty.value,
      variant: variant.value,
      total_sales: total_sales.value,
      //item_id: item_id.value,
      //farmer_detail_id: farmer_id.value,
    });

    toast.add({ severity: 'success', summary: 'Success', detail: response.data.message, life: 3000 });
    
    // Reset inputs
    qty.value = '';
    variant.value = '';
    total_sales.value = '';
    //item_id.value = '';
    //farmer_id.value = '';
  } catch (error) {
    if (error.response?.status === 422) {
      toast.add({
        severity: 'error',
        summary: 'Validation Error',
        detail: Object.values(error.response.data.errors).flat().join(', '),
        life: 4000,
      });
    } else {
      toast.add({
        severity: 'error',
        summary: 'Error',
        detail: 'Failed to add stock. Please try again.',
        life: 4000,
      });
    }
  } finally {
    loading.value = false;
  }
};
</script>

<template>
  <div class="p-6 max-w-xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold text-gray-800 mb-6 text-center">Add Stock</h2>

    <div class="space-y-4">
      <div>
        <label class="block text-gray-700 font-medium mb-2">Quantity (kg)</label>
        <input v-model="qty" type="number" class="w-full p-2 border rounded-md" placeholder="Enter quantity" />
      </div>

      <div>
        <label class="block text-gray-700 font-medium mb-2">Variant</label>
        <input v-model="variant" type="text" class="w-full p-2 border rounded-md" placeholder="e.g., White Oyster" />
      </div>

      <div>
        <label class="block text-gray-700 font-medium mb-2">Total Sales (₱)</label>
        <input v-model="total_sales" type="number" class="w-full p-2 border rounded-md" placeholder="Enter total sales" />
      </div>

    <!--<div>
        <label class="block text-gray-700 font-medium mb-2">Farmer ID</label>
        <input v-model="farmer_id" type="number" class="w-full p-2 border rounded-md" placeholder="Enter farmer ID" />
      </div>

      <div>
        <label class="block text-gray-700 font-medium mb-2">Item ID</label>
        <input v-model="item_id" type="number" class="w-full p-2 border rounded-md" placeholder="Enter item ID" />
      </div> -->

      <button
        :disabled="loading"
        @click="addStock"
        class="w-full bg-green-600 text-white font-semibold py-2 rounded-md hover:bg-green-700 disabled:bg-gray-400"
      >
        {{ loading ? 'Saving...' : 'Add Stock' }}
      </button>
    </div>
  </div>
</template>
