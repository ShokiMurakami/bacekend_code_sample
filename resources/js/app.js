import './bootstrap';
import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './App.vue';

// Routes
const routes = [
    {
        path: '/',
        name: 'home',
        component: () => import('./components/Home.vue'),
    },
];

// Router
const router = createRouter({
    history: createWebHistory(),
    routes,
});

// Create Vue App
const app = createApp(App);
app.use(router);
app.mount('#app');
