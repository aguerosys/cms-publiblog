{{-- Pie común de la web (pie + barra móvil + modal de contacto). Copia literal de /includes/footer.html. El banner de cookies lo crea /assets/js/cookies.js. Regenerar si cambia. --}}
<!-- Pie común + barra de WhatsApp en móvil + modal de contacto -->
<footer class="pie">
  <div class="pie__principal">
    <div class="contenedor">
      <p class="pie__titulo"><strong>Servicios</strong> e <strong>información</strong> de Hoswedaje</p>
      <div class="pie__rejilla">
        <nav class="pie__tarjeta" aria-labelledby="pie-servicios">
          <h2 class="pie__encabezado" id="pie-servicios">Servicios</h2>
          <ul class="pie__lista">
            <li><a href="/dominio/">Dominios</a></li>
            <li><a href="/hosting-web/">Hosting Web</a></li>
            <li><a href="/reseller-hosting/">Reseller</a></li>
            <li><a href="/servidores-virtuales/">Servidores Virtuales</a></li>
            <li><a href="/certificados-ssl/">Certificados SSL</a></li>
            <li><a href="/licencias-plesk/">Licencias Plesk</a></li>
            <li><a href="/antispam-perimetral/">AntiSPAM Perimetral</a></li>
            <li><a href="/hosting-web/sitejet/">Sitejet</a></li>
          </ul>
        </nav>
        <nav class="pie__tarjeta" aria-labelledby="pie-informacion">
          <h2 class="pie__encabezado" id="pie-informacion">Información</h2>
          <ul class="pie__lista">
            <li><a href="/quienes-somos/">Quienes Somos</a></li>
            <li><a href="/metodos-de-pago/">Métodos de Pago</a></li>
            <li><a href="/condiciones-generales-de-contratacion-informacion-previa-la-contratacion/">Condiciones de Contratación</a></li>
            <li><a href="/mapa-del-sitio/">Mapa del Sitio</a></li>
            <li><a href="https://clientes.hoswedaje.com/submitticket.php?step=2&amp;deptid=2" data-abre-modal="modal-contacto">Contacto</a></li>
            <li><a href="https://clientes.hoswedaje.com/clientarea.php">Zona Clientes</a></li>
            <li><a href="/centro-de-datos/">Centro de Datos</a></li>
            <li><a href="/blog/promociones/">Promociones</a></li>
          </ul>
        </nav>
        <nav class="pie__tarjeta" aria-labelledby="pie-cms">
          <h2 class="pie__encabezado" id="pie-cms">Hosting CMS</h2>
          <ul class="pie__lista">
            <li><a href="/hosting-web/hosting-wordpress/">Hosting WordPress</a></li>
            <li><a href="/hosting-web/hosting-prestashop/">Hosting PrestaShop</a></li>
            <li><a href="/hosting-web/hosting-joomla/">Hosting Joomla</a></li>
            <li><a href="/hosting-web/hosting-drupal/">Hosting Drupal</a></li>
            <li><a href="/hosting-web/hosting-magento/">Hosting Magento</a></li>
            <li><a href="/hosting-web/hosting-moodle/">Hosting Moodle</a></li>
          </ul>
        </nav>
        <div class="pie__tarjeta">
          <h2 class="pie__encabezado">Blog</h2>
          <p>Visita nuestro <a href="/blog/"><strong>Blog</strong></a></p>
        </div>
      </div>
    </div>
  </div>

  <div class="pie__inferior">
    <div class="contenedor pie__inferior-interior">
      <p class="pie__legal">© 2026 Hoswedaje.com. Todos los derechos reservados.
        <a href="/politica-de-privacidad/">Política de Privacidad</a> |
        <a href="/politica-de-cookies/">Cookies</a> |
        <a href="/aviso-legal/">Aviso Legal</a> |
        <a href="/condiciones-generales-de-contratacion-informacion-previa-la-contratacion/">Condiciones de Contratación</a> |
        <a href="/metodos-de-pago/">Métodos de Pago</a> |
        <a href="/mapa-del-sitio/">Mapa del sitio</a> |
        <a href="/politica-de-cookies/" data-cookies-configurar>Configurar cookies</a>
      </p>
      <ul class="pie__redes">
        <li><a class="red red--facebook" href="https://www.facebook.com/Hoswedaje/" target="_blank" rel="noopener" aria-label="Hoswedaje en Facebook"><svg aria-hidden="true"><use href="#i-facebook"/></svg></a></li>
        <li><a class="red red--x" href="https://twitter.com/hoswedaje" target="_blank" rel="noopener" aria-label="Hoswedaje en X"><svg aria-hidden="true"><use href="#i-x"/></svg></a></li>
        <li><a class="red red--linkedin" href="https://www.linkedin.com/company/2691300/" target="_blank" rel="noopener" aria-label="Hoswedaje en LinkedIn"><svg aria-hidden="true"><use href="#i-linkedin"/></svg></a></li>
        <li><a class="red red--instagram" href="https://www.instagram.com/hoswedaje/" target="_blank" rel="noopener" aria-label="Hoswedaje en Instagram"><svg aria-hidden="true"><use href="#i-instagram"/></svg></a></li>
      </ul>
    </div>
  </div>
</footer>

<!-- Barra fija de accesos rápidos (solo móvil y tableta) -->
<nav class="barra-movil" aria-label="Accesos rápidos">
  <a href="tel:+34911015757"><span class="barra-movil__icono"><svg aria-hidden="true"><use href="#i-telefono"/></svg></span>Llamar</a>
  <a href="https://clientes.hoswedaje.com/submitticket.php?step=2&amp;deptid=2"><span class="barra-movil__icono"><svg aria-hidden="true"><use href="#i-sobre"/></svg></span>Ticket</a>
  <a href="https://clientes.hoswedaje.com/clientarea.php"><span class="barra-movil__icono"><svg aria-hidden="true"><use href="#i-usuario"/></svg></span>Clientes</a>
  <a href="https://wa.me/34911015757" target="_blank" rel="noopener"><span class="barra-movil__icono barra-movil__icono--whatsapp"><svg aria-hidden="true"><use href="#i-whatsapp"/></svg></span>WhatsApp</a>
</nav>

<!-- Modal de contacto. Mismo endpoint, cliente y token que includes/contacto.html -->
<div class="modal" id="modal-contacto" role="dialog" aria-modal="true" aria-labelledby="modal-contacto-titulo" hidden>
  <div class="modal__fondo" data-cierra-modal></div>
  <div class="modal__caja">
    <button class="modal__cerrar" type="button" data-cierra-modal aria-label="Cerrar"><svg aria-hidden="true"><use href="#i-cerrar"/></svg></button>
    <h2 class="modal__titulo" id="modal-contacto-titulo">Contacta con Hoswedaje</h2>
    <p class="modal__texto">Llámanos al <a href="tel:+34911015757">91 101 57 57</a> o déjanos tu mensaje.</p>
    <form class="formulario" method="POST" action="https://ENDPOINT_PENDIENTE/submit.php?c=CLIENTE_PENDIENTE&amp;t=TOKEN_PENDIENTE">
      <!-- <input type="hidden" name="_redirect" value="https://www.hoswedaje.com/gracias-formulario/"> -->
      <input name="_honeypot" style="display:none" tabindex="-1" autocomplete="off" aria-hidden="true">
      <div class="formulario__campo">
        <label for="f-modal-nombre">Nombre</label>
        <input id="f-modal-nombre" name="nombre" type="text" autocomplete="name" required>
      </div>
      <div class="formulario__campo">
        <label for="f-modal-email">Email</label>
        <input id="f-modal-email" name="email" type="email" autocomplete="email" required>
      </div>
      <div class="formulario__campo">
        <label for="f-modal-telefono">Teléfono <span class="formulario__opcional">(opcional)</span></label>
        <input id="f-modal-telefono" name="telefono" type="tel" autocomplete="tel">
      </div>
      <div class="formulario__campo">
        <label for="f-modal-mensaje">Mensaje</label>
        <textarea id="f-modal-mensaje" name="mensaje" rows="4" required></textarea>
      </div>
      <p class="formulario__legal">Al enviar aceptas que tratemos tus datos para responder a tu consulta. Más información en la <a href="/politica-de-privacidad/">política de privacidad</a>.</p>
      <button class="boton boton--azul" type="submit"><svg aria-hidden="true"><use href="#i-flecha"/></svg>Enviar</button>
    </form>
  </div>
</div>
