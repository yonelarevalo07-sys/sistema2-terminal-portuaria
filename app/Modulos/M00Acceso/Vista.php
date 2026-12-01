<?php

switch ($seccionVista) {
    case 'acceso': ?>
<div class="portal-auth">
    <div class="portal-story">
        <p class="portal-eyebrow"><span></span> PERSONAS QUE CONECTAN LA OPERACIÓN</p>
        <h2>Cada movimiento<br> empieza con<br> <em>un equipo.</em></h2>
        <p class="portal-story-copy">Tu espacio de trabajo para coordinar cada llegada, cada movimiento y cada decisión de la terminal.</p>
        <div class="portal-story-footer">
            <span class="portal-story-symbol" aria-hidden="true"><svg class="ui-icon"><use href="/assets/img/simbolos.svg#ship"></use></svg></span>
            <span>Una terminal. Una operación conectada.<small>MARÍTIMO · PATIO · GATE</small></span>
        </div>
    </div>
    <section class="auth-card" aria-labelledby="titulo-acceso">
        <header class="auth-card-heading">
            <p class="auth-card-kicker"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#anchor"></use></svg> PORTAL DEL PERSONAL</p>
            <h1 id="titulo-acceso">Bienvenido de nuevo.</h1>
            <p>Ingresa tus credenciales para continuar.</p>
        </header>
        <?php if (($aviso ?? null) !== null): ?>
        <p class="auth-message auth-message-success" role="status"><?= e($aviso) ?></p>
        <?php endif ?>
        <?php if ($mensaje !== null): ?>
        <p class="auth-message auth-message-error" role="alert"><?= e($mensaje) ?></p>
        <?php endif ?>
        <form class="auth-form" method="post" action="/login">
            <?= \App\Nucleo\Csrf::campo() ?>
            <div class="auth-field">
                <label for="email">Correo electrónico</label>
                <div class="auth-input">
                    <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#mail"></use></svg>
                    <input id="email" name="email" type="email" value="<?= e($email) ?>" required autocomplete="username" placeholder="nombre@tpbs.test">
                </div>
            </div>
            <div class="auth-field">
                <label for="clave">Contraseña</label>
                <div class="auth-input auth-password">
                    <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#lock"></use></svg>
                    <input id="clave" name="clave" type="password" required autocomplete="current-password" placeholder="Ingresa tu contraseña">
                    <button class="password-toggle" type="button" aria-label="Mostrar contraseña" aria-controls="clave" aria-pressed="false"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#eye"></use></svg></button>
                </div>
            </div>
            <button class="auth-primary" type="submit">Iniciar sesión <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></button>
        </form>
        <p class="auth-account-note"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#shield"></use></svg><span>Tu tipo de empleado se reconoce automáticamente desde tu cuenta.</span></p>
        <div class="auth-create-account">
            <div><strong>¿Aún no tienes una cuenta?</strong></div>
            <a href="/registro">Crear cuenta <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></a>
        </div>
    </section>
    <p class="portal-page-note">BAHÍA SERENA <span>TERMINAL PORTUARIA · SISTEMA 2</span></p>
</div>
<?php break;

    case 'registro': ?>
<div class="portal-auth portal-registration">
    <div class="portal-story">
        <p class="portal-eyebrow"><span></span> PERSONAS QUE CONECTAN LA OPERACIÓN</p>
        <h2>Tu talento.<br> Nuestro siguiente<br> <em>movimiento.</em></h2>
        <p class="portal-story-copy">Forma parte de un equipo que conecta la operación portuaria, desde la primera llegada hasta el último movimiento.</p>
        <div class="portal-story-footer">
            <span class="portal-story-symbol" aria-hidden="true"><svg class="ui-icon"><use href="/assets/img/simbolos.svg#ship"></use></svg></span>
            <span>Una terminal. Una operación conectada.<small>MARÍTIMO · PATIO · GATE</small></span>
        </div>
    </div>
    <section class="auth-card auth-register-card" aria-labelledby="titulo-registro">
        <?php if ($completado): ?>
        <div class="auth-complete" role="status">
            <span class="auth-complete-icon" aria-hidden="true"><svg class="ui-icon"><use href="/assets/img/simbolos.svg#check"></use></svg></span>
            <p class="auth-card-kicker">REGISTRO DE PERSONAL</p>
            <h1 id="titulo-registro">Solicitud enviada</h1>
            <p class="auth-complete-description">Tu cuenta está pendiente de aprobación. Administración revisará tu solicitud y activará el acceso.</p>
            <div class="auth-pending-note"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#shield"></use></svg><span>El acceso estará disponible después de la revisión.</span></div>
            <a class="auth-primary" href="/login">Volver a iniciar sesión <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></a>
        </div>
        <?php else: ?>
        <header class="auth-card-heading">
            <p class="auth-card-kicker"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#anchor"></use></svg> REGISTRO DE PERSONAL</p>
            <h1 id="titulo-registro">Crea tu cuenta</h1>
            <p>Completa tus datos para solicitar acceso.</p>
        </header>
        <?php if ($mensaje !== null): ?>
        <p class="auth-message auth-message-error" role="alert"><?= e($mensaje) ?></p>
        <?php endif ?>
        <form class="auth-form auth-registration-form" method="post" action="/registro">
            <?= \App\Nucleo\Csrf::campo() ?>
            <div class="auth-registration-fields">
                <div class="auth-field">
                    <label for="nombre">Nombre completo</label>
                    <div class="auth-input">
                        <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#users"></use></svg>
                        <input id="nombre" name="nombre" type="text" value="<?= e($datos['nombre'] ?? '') ?>" required maxlength="120" autocomplete="name" placeholder="Nombres y apellidos">
                    </div>
                </div>
                <div class="auth-field">
                    <label for="email">Correo electrónico</label>
                    <div class="auth-input">
                        <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#mail"></use></svg>
                        <input id="email" name="email" type="email" value="<?= e($datos['email'] ?? '') ?>" required maxlength="254" autocomplete="email" placeholder="nombre@tpbs.test">
                    </div>
                </div>
                <div class="auth-field auth-field-wide">
                    <label for="rol_id">Tipo de empleado</label>
                    <div class="auth-input auth-select">
                        <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#layers"></use></svg>
                        <select id="rol_id" name="rol_id" required>
                            <option value="" <?= (int) ($datos['rol_id'] ?? 0) === 0 ? 'selected' : '' ?> disabled>Selecciona tu tipo de empleado</option>
                            <?php foreach ($roles as $rol): ?>
                            <option value="<?= e((string) $rol['id']) ?>" <?= (int) ($datos['rol_id'] ?? 0) === (int) $rol['id'] ? 'selected' : '' ?>><?= e($rol['nombre']) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                </div>
                <div class="auth-field">
                    <label for="clave">Contraseña</label>
                    <div class="auth-input auth-password">
                        <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#lock"></use></svg>
                        <input id="clave" name="clave" type="password" required minlength="12" maxlength="1024" autocomplete="new-password" aria-describedby="ayuda-clave" placeholder="Mín. 12 caracteres">
                        <button class="password-toggle" type="button" aria-label="Mostrar contraseña" aria-controls="clave" aria-pressed="false"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#eye"></use></svg></button>
                    </div>
                </div>
                <div class="auth-field">
                    <label for="confirmacion_clave">Confirmar contraseña</label>
                    <div class="auth-input auth-password">
                        <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#lock"></use></svg>
                        <input id="confirmacion_clave" name="confirmacion_clave" type="password" required minlength="12" maxlength="1024" autocomplete="new-password" placeholder="Repite la clave">
                        <button class="password-toggle" type="button" aria-label="Mostrar confirmación de contraseña" aria-controls="confirmacion_clave" aria-pressed="false"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#eye"></use></svg></button>
                    </div>
                </div>
            </div>
            <p class="auth-field-help" id="ayuda-clave">Usa al menos 12 caracteres.</p>
            <button class="auth-primary" type="submit">Crear cuenta <svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#arrow"></use></svg></button>
        </form>
        <p class="auth-account-note"><svg class="ui-icon" aria-hidden="true"><use href="/assets/img/simbolos.svg#shield"></use></svg><span>Administración revisará tu solicitud y activará el acceso.</span></p>
        <p class="auth-back-link">¿Ya tienes una cuenta? <a href="/login">Iniciar sesión <span aria-hidden="true">↗</span></a></p>
        <?php endif ?>
    </section>
    <p class="portal-page-note">BAHÍA SERENA <span>TERMINAL PORTUARIA · SISTEMA 2</span></p>
</div>
<?php break;

    default:
        throw new \RuntimeException('Sección de vista inexistente.');
}
