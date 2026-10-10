<?php
/**
 * Legacy compatibility redirect.
 * Separate admin page "Вертикали продукта" is removed: verticals are activated
 * by template selection and checked inside utilities/final_audit as "Финальный Аудит".
 */
class ProductVerticalsController
{
    public function __construct($config = []) {}
    public function allowedActions(): array { return ['index']; }
    public function index($id = null): array
    {
        header('Location: ?page=final_audit');
        exit;
    }
}
