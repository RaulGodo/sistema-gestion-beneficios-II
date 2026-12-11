<?php
session_start();

if (
    !isset($_SESSION["dniadmin"]) ||
    $_SESSION["rol"] != "administrador"
) {
    header("Location: ../formlogin.php");
    exit();
}

$rolPerfil = "administrador";
$claveDni = "dniadmin";
$urlVolver = "inicio_admin.php";

require("../perfil_comun.php");
