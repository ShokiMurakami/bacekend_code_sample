<template>
    <div id="app">
        <nav class="bg-gray-800 p-4">
            <div class="container mx-auto">
                <router-link to="/" class="text-white font-bold text-xl">
                    Laravel + Vue.js
                </router-link>
            </div>
        </nav>
        <main class="container mx-auto p-4">
            <router-view />
        </main>
    </div>
</template>

<script setup>
// App component
</script>
