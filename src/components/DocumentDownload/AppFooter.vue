<!--
This is the AppFooter component. It is used to display the footer credits of the page.
-->
<script setup lang="ts">
</script>

<template>
	<!-- container for the footer credits -->
	<div :class="$style.footerCredits">
		Mihuț Luca-Adrian, Universitatea Politehnica Timișoara, Facultatea de Automatică și Calculatoare, Specializarea TI <a href="mailto:luca.mihut@student.upt.ro">luca.mihut@student.upt.ro</a>,
		<a href="https://github.com/lukettoOoO" target="_blank" rel="noopener noreferrer">GitHub</a> |
		<a href="https://gitlab.upt.ro/luca.mihut/dcti-staff-timekeeping-app" target="_blank" rel="noopener noreferrer">GitLab</a> |
		Coordinators: Lecturer Dr. Eng. Răzvan Cioargă, Lecturer Dr. Eng. Valentin Stângaciu
	</div>
</template>

<style module>
/* style for the footer container (theme-adaptive Light & Dark) */
.footerCredits {
	text-align: center;
	font-size: 12px;
	color: var(--color-text-maxcontrast, #666);
	margin-top: 60px;
	padding-bottom: 20px;
}

/* style for the footer anchor links */
.footerCredits a {
	color: var(--color-text-maxcontrast, #666);
	text-decoration: none;
}

/* style for anchor links hover state */
.footerCredits a:hover {
	text-decoration: underline;
	color: var(--color-main-text, #222);
}
</style>
