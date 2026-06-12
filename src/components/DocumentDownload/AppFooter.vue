<template>
    <div :class="$style.footerCredits">
        Mihuț Luca-Adrian, Universitatea Politehnica Timișoara, <a href="mailto:luca.mihut@student.upt.ro">luca.mihut@student.upt.ro</a>, 
        <a href="https://github.com/lukettoOoO" target="_blank" rel="noopener noreferrer">GitHub</a> | 
        <a href="https://gitlab.upt.ro/luca.mihut/dcti-staff-timekeeping-app" target="_blank" rel="noopener noreferrer">GitLab</a>
    </div>
</template>

<script setup lang="ts">

</script>

<style module>
.footerCredits {
    text-align: center;
    font-size: 12px;
    color: #666;
    margin-top: 60px;
    padding-bottom: 20px;
}

.footerCredits a {
    color: #666;
    text-decoration: none;
}

.footerCredits a:hover {
    text-decoration: underline;
    color: #888;
}
</style>
