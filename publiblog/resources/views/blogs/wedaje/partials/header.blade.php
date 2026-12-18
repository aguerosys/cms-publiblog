{{-- Cabecera común de la web (sprite de iconos + saltar al contenido + cabecera). Copia literal de /includes/sprite.html y /includes/header.html. Regenerar si cambian. --}}
<!-- Sprite SVG común: se usa con <svg><use href="#i-nombre"/></svg> -->
<svg xmlns="http://www.w3.org/2000/svg" class="sprite" aria-hidden="true" focusable="false">
  <symbol id="i-flecha" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M4 12h15M13 6l6 6-6 6"/></symbol>
  <symbol id="i-lista" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" d="M5 9h14M5 15h14"/></symbol>
  <symbol id="i-menu" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" d="M3 6h18M3 12h18M3 18h18"/></symbol>
  <symbol id="i-cerrar" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></symbol>
  <symbol id="i-abajo" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></symbol>
  <symbol id="i-sobre" viewBox="0 0 24 24"><path fill="currentColor" d="M3 5h18a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zm1 2.3V17h16V7.3l-8 5.4-8-5.4zM5.6 7l6.4 4.3L18.4 7H5.6z"/></symbol>
  <symbol id="i-usuario" viewBox="0 0 24 24"><path fill="currentColor" d="M12 2a10 10 0 1 1 0 20 10 10 0 0 1 0-20zm0 13c-2.6 0-4.9 1.2-6 3.1A8 8 0 0 0 12 20a8 8 0 0 0 6-1.9c-1.1-1.9-3.4-3.1-6-3.1zm0-9a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7z"/></symbol>
  <symbol id="i-telefono" viewBox="0 0 24 24"><path fill="currentColor" d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2c.3-.3.7-.4 1-.2 1.1.4 2.3.6 3.6.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1A17 17 0 0 1 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.5.6 3.6.1.3 0 .7-.2 1l-2.3 2.2z"/></symbol>
  <symbol id="i-whatsapp" viewBox="0 0 24 24"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.6 0-3.1-.4-4.4-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.7-1.4.1-.2 0-.3 0-.5l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3c-.3.3-1 1-1 2.4s1 2.8 1.2 3c.1.2 2 3.1 4.9 4.3 1.8.8 2.5.8 3.4.7.5-.1 1.6-.7 1.9-1.3.2-.6.2-1.2.2-1.3-.1-.2-.3-.2-.5-.3z"/></symbol>
  <symbol id="i-facebook" viewBox="0 0 24 24"><path fill="currentColor" d="M13.5 22v-8h2.7l.4-3.2h-3.1V8.8c0-.9.3-1.5 1.6-1.5h1.6V4.4c-.3 0-1.3-.1-2.4-.1-2.4 0-4 1.4-4 4.1v2.4H7.6V14h2.7v8h3.2z"/></symbol>
  <symbol id="i-x" viewBox="0 0 24 24"><path fill="currentColor" d="M17.8 3h3.1l-6.8 7.7L22 21h-6.2l-4.9-6.4L5.3 21H2.2l7.2-8.3L2 3h6.4l4.4 5.8L17.8 3zm-1.1 16.2h1.7L7.4 4.7H5.6l11.1 14.5z"/></symbol>
  <symbol id="i-linkedin" viewBox="0 0 24 24"><path fill="currentColor" d="M4.98 3.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5zM3 9.5h4V21H3V9.5zm6.5 0h3.8v1.6h.1c.5-1 1.8-2 3.8-2 4 0 4.8 2.6 4.8 6.1V21h-4v-5.1c0-1.2 0-2.8-1.7-2.8s-2 1.3-2 2.7V21h-4V9.5z"/></symbol>
  <symbol id="i-instagram" viewBox="0 0 24 24"><path fill="currentColor" d="M12 2.2c3.2 0 3.6 0 4.8.1 3.3.1 4.8 1.7 4.9 4.9.1 1.3.1 1.6.1 4.8s0 3.6-.1 4.8c-.1 3.2-1.7 4.8-4.9 4.9-1.3.1-1.6.1-4.8.1s-3.6 0-4.8-.1c-3.3-.1-4.8-1.7-4.9-4.9C2.2 15.6 2.2 15.2 2.2 12s0-3.6.1-4.8C2.4 3.9 3.9 2.4 7.2 2.3 8.4 2.2 8.8 2.2 12 2.2zm0 4.7a5.1 5.1 0 1 0 0 10.2 5.1 5.1 0 0 0 0-10.2zm0 8.4a3.3 3.3 0 1 1 0-6.6 3.3 3.3 0 0 1 0 6.6zm5.3-9.8a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 0 0 0-2.4z"/></symbol>
</svg>
<!-- Cabecera común a todas las páginas -->
<a class="saltar" href="#contenido">Saltar al contenido</a>
<header class="cabecera" id="cabecera">
  <div class="cabecera__interior">
    <a class="cabecera__logo" href="/" aria-label="Hoswedaje, ir al inicio">
      <picture>
        <source srcset="/assets/img/logo-hoswedaje.webp" type="image/webp">
        <img src="/assets/img/logo-hoswedaje.png" alt="Hoswedaje" width="300" height="56">
      </picture>
    </a>

    <button class="cabecera__hamburguesa" type="button" aria-expanded="false" aria-controls="menu-principal" aria-label="Abrir menú">
      <svg class="icono icono--abrir" aria-hidden="true"><use href="#i-menu"/></svg>
      <svg class="icono icono--cerrar" aria-hidden="true"><use href="#i-cerrar"/></svg>
    </button>

    <nav class="menu" id="menu-principal" aria-label="Menú principal">
      <ul class="menu__lista">
        <li class="menu__item menu__item--padre">
          <a class="menu__enlace" href="/hosting-web/">Hosting</a>
          <button class="menu__desplegar" type="button" aria-expanded="false" aria-controls="sub-hosting" aria-label="Ver planes de hosting"><svg aria-hidden="true"><use href="#i-abajo"/></svg></button>
          <ul class="submenu" id="sub-hosting">
            <li><a href="/hosting-web/hosting-apartamento/">Plan Apartamento</a></li>
            <li><a href="/hosting-web/hosting-piso/">Plan Piso</a></li>
            <li><a href="/hosting-web/hosting-duplex/">Plan Duplex</a></li>
            <li><a href="/hosting-web/hosting-atico-luxe/">Plan Ático Luxe</a></li>
          </ul>
        </li>
        <li class="menu__item menu__item--padre">
          <a class="menu__enlace" href="/servidores-administrados/">VPS</a>
          <button class="menu__desplegar" type="button" aria-expanded="false" aria-controls="sub-vps" aria-label="Ver planes VPS"><svg aria-hidden="true"><use href="#i-abajo"/></svg></button>
          <ul class="submenu" id="sub-vps">
            <li><a href="/servidores-virtuales/vps-adosado/">VPS Adosado</a></li>
            <li><a href="/servidores-virtuales/vps-chalet/">VPS Chalet</a></li>
            <li><a href="/servidores-virtuales/vps-villa/">VPS Plan Villa</a></li>
            <li><a href="/servidores-virtuales/">Servidor Virtual</a></li>
          </ul>
        </li>
        <li class="menu__item menu__item--padre">
          <a class="menu__enlace" href="/reseller-hosting/">Reseller</a>
          <button class="menu__desplegar" type="button" aria-expanded="false" aria-controls="sub-reseller" aria-label="Ver planes reseller"><svg aria-hidden="true"><use href="#i-abajo"/></svg></button>
          <ul class="submenu" id="sub-reseller">
            <li><a href="/reseller-hosting/reseller-hotel/">Plan Hotel</a></li>
            <li><a href="/reseller-hosting/reseller-gran-hotel/">Plan Gran Hotel</a></li>
            <li><a href="/reseller-hosting/reseller-resort/">Plan Resort</a></li>
          </ul>
        </li>
        <li class="menu__item menu__item--padre">
          <a class="menu__enlace" href="/dominio/">Dominios</a>
          <button class="menu__desplegar" type="button" aria-expanded="false" aria-controls="sub-dominios" aria-label="Ver opciones de dominios"><svg aria-hidden="true"><use href="#i-abajo"/></svg></button>
          <ul class="submenu" id="sub-dominios">
            <li><a href="/dominio/tarifas/">Tarifas Dominios</a></li>
            <li><a href="/dominio/dominios-es-regionales/">.es y Regionales</a></li>
            <li><a href="/dominio/dominios-com-genericos/">.com y Genéricos</a></li>
          </ul>
        </li>
        <li class="menu__item menu__item--padre">
          <button class="menu__enlace menu__enlace--boton menu__desplegar menu__desplegar--texto" type="button" aria-expanded="false" aria-controls="sub-otros">Otros Servicios<svg aria-hidden="true"><use href="#i-abajo"/></svg></button>
          <ul class="submenu" id="sub-otros">
            <li><a href="/antispam-perimetral/">Protección AntiSPAM</a></li>
            <li><a href="/certificados-ssl/">Certificados SSL</a></li>
            <li><a href="/licencias-plesk/">Licencias PLESK</a></li>
            <li><a href="/hosting-web/sitejet/">Sitejet</a></li>
            <li><a href="/modulards/">Modular DS</a></li>
          </ul>
        </li>
        <li class="menu__item"><a class="menu__enlace" href="/blog/">Blog</a></li>
        <li class="menu__item menu__item--telefono"><a class="menu__enlace" href="tel:+34911015757"><svg class="icono" aria-hidden="true"><use href="#i-telefono"/></svg>91 101 57 57</a></li>
      </ul>
      <ul class="menu__iconos">
        <li><a href="https://clientes.hoswedaje.com/submitticket.php?step=2&amp;deptid=2" data-abre-modal="modal-contacto" aria-label="Contacta con nosotros" title="Contacta"><svg aria-hidden="true"><use href="#i-sobre"/></svg></a></li>
        <li><a href="https://wa.me/34911015757" target="_blank" rel="noopener" aria-label="Escríbenos por WhatsApp (se abre en una pestaña nueva)" title="WhatsApp"><svg aria-hidden="true"><use href="#i-whatsapp"/></svg></a></li>
        <li><a href="https://clientes.hoswedaje.com/clientarea.php" aria-label="Zona Clientes" title="Zona Clientes"><svg aria-hidden="true"><use href="#i-usuario"/></svg></a></li>
      </ul>
    </nav>
  </div>
</header>
