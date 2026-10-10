<?php
/**
 * Enix CMS - Интерфейс для работы с базой данных
 */

namespace Enix\Database;

interface DatabaseInterface
{
    /**
     * Подключение к базе данных
     */
    public function connect(): bool;
    
    /**
     * Закрытие соединения
     */
    public function close(): void;
    
    /**
     * Выполнение произвольного запроса
     */
    public function query(string $sql, array $params = []): mixed;
    
    /**
     * Получить одну запись
     */
    public function findOne(string $table, array $conditions = []): ?array;
    
    /**
     * Получить все записи
     */
    public function findAll(string $table, array $conditions = [], array $options = []): array;
    
    /**
     * Вставить запись
     */
    public function insert(string $table, array $data): int;
    
    /**
     * Обновить записи
     */
    public function update(string $table, array $data, array $conditions): int;
    
    /**
     * Удалить записи
     */
    public function delete(string $table, array $conditions): int;
    
    /**
     * Подсчет записей
     */
    public function count(string $table, array $conditions = []): int;
    
    /**
     * Начать транзакцию
     */
    public function beginTransaction(): bool;
    
    /**
     * Подтвердить транзакцию
     */
    public function commit(): bool;
    
    /**
     * Откатить транзакцию
     */
    public function rollback(): bool;
    
    /**
     * Экранирование значения
     */
    public function escape($value): string;
    
    /**
     * Получить последний вставленный ID
     */
    public function lastInsertId(): int;
    
    /**
     * Получить тип базы данных
     */
    public function getType(): string;
}
