<script setup>
import { ref, onMounted } from 'vue';
import { ProductService } from '@/service/ProductService';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import Button from 'primevue/button';
import { useToast } from 'primevue/usetoast';


const showPreOrder = ref(false);
const selectedProduct = ref(null);
const orderQty = ref(1);

const products = [
  { name: 'White Oyster', desc: 'Classic oyster mushrooms with mild flavor', price: 180, stock: 25 },
  { name: 'Brown', desc: 'Rich, earthy flavor perfect for hearty dishes', price: 150, stock: 18 },
  { name: 'Mixed', desc: 'Variety pack of different oyster mushroom types', price: 200, stock: 12 }
];

const openPreOrder = (product) => {
  selectedProduct.value = product;
  orderQty.value = 1;
  showPreOrder.value = true;
};

const closePreOrder = () => {
  showPreOrder.value = false;
};

</script>

<template>
  <div class="p-6">
    <h1 class="text-2xl font-bold mb-4">Consumer Dashboard</h1>

    <!-- PRODUCT CARDS -->
    <div class="grid grid-cols-3 gap-6">
      <div v-for="product in products" :key="product.name" class="p-4 rounded-lg shadow-md bg-white">
        <h2 class="text-lg font-semibold">{{ product.name }}</h2>
        <p class="text-sm text-gray-600">{{ product.desc }}</p>
        <p class="mt-2 font-bold">₱{{ product.price }} <span class="text-sm text-gray-500">per kilogram</span></p>
        <p class="text-xs text-gray-500 mt-1">{{ product.stock }}kg available</p>

        <button
          class="w-full mt-3 bg-orange-500 hover:bg-orange-600 text-white py-2 px-4 rounded-lg"
          @click="openPreOrder(product)"
        >
          Place Order
        </button>
      </div>
    </div>

    <!-- PRE-ORDER OVERLAY -->
    <div v-if="showPreOrder" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white p-6 rounded-xl shadow-lg w-[400px] relative">
        <button class="absolute top-3 right-3 text-gray-600 hover:text-black" @click="closePreOrder">✖</button>

        <h2 class="text-xl font-bold mb-2">Pre-Order: {{ selectedProduct?.name }}</h2>
        <p class="text-sm text-gray-600 mb-4">{{ selectedProduct?.desc }}</p>

        <!-- Quantity -->
        <label class="block text-sm font-medium">Quantity (kg)</label>
        <input type="number" min="1" v-model="orderQty" class="w-full border rounded p-2 mb-4" />

        <!-- Total -->
        <p class="mb-4 text-lg font-semibold">
          Total: ₱{{ orderQty * selectedProduct.price }}
        </p>

        <!-- Actions -->
        <div class="flex flex-col gap-3">
          <button class="bg-orange-500 hover:bg-orange-600 text-white py-2 px-4 rounded">
            Proceed to Payment
          </button>
          <a href="/myorders" class="bg-gray-200 hover:bg-gray-300 text-gray-700 text-center py-2 px-4 rounded">
            Check My Orders
          </a>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
</style>
