<?php
if (is_post()) {
    logout_user();
}
redirect(url('connexion'));
