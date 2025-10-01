    <script setup>
import { ref } from 'vue'
import apiClient from '@/axios.js';
import InputNumber from 'primevue/inputnumber'
import Button from 'primevue/button'
import Select from 'primevue/select';

const form=ref({
  qty: '',
  variant: '',
  total_sales: ''
});

const message = ref('')


const variantoption = [
  { name: 'White' },
  { name: 'Brown' }
]




// method
const saveHarvest = async () => {
  try {

    const res = await apiClient.post('/harvest', form.value);
    console.log(res.data);
    message.value = res.data.message || 'Saved!'
  } catch (err) {
    if (err.response?.status === 422) {
      message.value = Object.values(err.response.data.errors).flat().join(', ')
    } else {
      message.value = 'Error occurred.'
    }
  }
}
</script>


<template>
  <div class="p-6 max-w-md mx-auto">
    <div class="card shadow-md p-6 rounded-lg bg-white dark:bg-surface-900">
      <h2 class="font-semibold text-xl mb-4 text-surface-900 dark:text-surface-0">Add Harvest</h2>
      <InputGroup class="mb-6">
        <InputNumber v-model="form.qty" showButtons mode="decimal" class="w-full mb-6" inputClass="w-full"
          placeholder="Input Quantity" />
        <InputGroupAddon>
          <i>kg</i>
        </InputGroupAddon>
      </InputGroup>
      <Select v-model="form.variant" :options="variantoption" optionLabel="name" optionValue="name"
        placeholder="Select Variant" inputClass="w-full" class="w-full md:w-56 mb-5" />
      <InputGroup class="mb-6">
        <InputGroupAddon>
          <i>₱</i>
        </InputGroupAddon>
        <InputNumber v-model="form.total_sales" showButtonsmode="decimal" placeholder="Total Sales" class="w-full" />
      </InputGroup>

      <div class="flex flex-col gap-4">
        <Button type="submit" @click="saveHarvest" severity="secondary"
          label="Submit" raised class="w-full" />

      </div>
    </div>


  </div>
</template>

<style scoped></style>
