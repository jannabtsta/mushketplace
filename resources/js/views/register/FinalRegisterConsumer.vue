<template>
  <div class="registration-container">
    <h2>Consumer Registration</h2>
    <form @submit.prevent="submitConsumer">
     
      <div>
        <label>Delivery Address:</label>
        <input type="text" v-model="form.delivery_address" required />
      </div>
      <button type="submit">Register as Consumer</button>
    </form>

    <div v-if="errors.length">
      <h4>Errors:</h4>
      <ul>
        <li v-for="(err, index) in errors" :key="index">{{ err }}</li>
      </ul>
    </div>

    <div v-if="successMessage">
      <p>{{ successMessage }}</p>
    </div>
  </div>
</template>

<script>
import axios from "axios";
import { ref } from "vue";

export default {
  setup() {
    const form = ref({
        
      delivery_address: ""
    });

    const errors = ref([]);
    const successMessage = ref("");

    const submitConsumer = async () => {
      errors.value = [];
      successMessage.value = "";
      try {
        const response = await axios.post("/api/final-register-consumer", form.value);
        successMessage.value = response.data.message;
        form.value = { delivery_address: "" };
      } catch (err) {
        if (err.response && err.response.data.errors) {
          errors.value = Object.values(err.response.data.errors).flat();
        } else {
          errors.value = ["An unexpected error occurred"];
        }
      }
    };

    return { form, errors, successMessage, submitConsumer };
  }
};
</script>

<style scoped>
.registration-container {
  max-width: 400px;
  margin: auto;
  padding: 1rem;
  border: 1px solid #ccc;
  border-radius: 8px;
}
form div {
  margin-bottom: 0.5rem;
}
button {
  padding: 0.5rem 1rem;
  cursor: pointer;
}
</style>
