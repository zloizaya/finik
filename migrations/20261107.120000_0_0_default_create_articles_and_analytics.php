<?php

declare(strict_types=1);

namespace App\Migration;

use Cycle\Migrations\Migration;

class OrmDefaultCreateArticlesAndAnalytics extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('articles')
            ->addColumn('id', 'primary', ['nullable' => false])
            ->addColumn('name', 'string', ['size' => 255, 'nullable' => false])
            ->addColumn('type', 'string', ['size' => 16, 'nullable' => false])
            ->addColumn('category_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('is_active', 'boolean', ['nullable' => false, 'default' => true])
            ->addColumn('description', 'text', ['nullable' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['nullable' => false])
            ->addColumn('updated_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addColumn('deleted_at', 'datetime', ['nullable' => true, 'default' => null])
            ->addIndex(['type'], ['name' => 'articles_index_type'])
            ->addIndex(['category_id'], ['name' => 'articles_index_category_id'])
            ->addIndex(['is_active'], ['name' => 'articles_index_is_active'])
            ->addForeignKey(['category_id'], 'category', ['id'], [
                'name' => 'articles_fk_category',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->create();

        $this->database()->execute(
            'CREATE UNIQUE INDEX articles_unique_name_type ON articles (lower(name), type)',
        );
        $this->database()->execute(
            "ALTER TABLE articles ADD CONSTRAINT articles_check_type CHECK (type IN ('income', 'expense'))",
        );

        $this->table('transactions')
            ->addColumn('article_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('product_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addColumn('employee_id', 'bigInteger', ['nullable' => true, 'default' => null])
            ->addIndex(['article_id'], ['name' => 'transactions_index_article_id'])
            ->addIndex(['product_id'], ['name' => 'transactions_index_product_id'])
            ->addIndex(['employee_id'], ['name' => 'transactions_index_employee_id'])
            ->addForeignKey(['article_id'], 'articles', ['id'], [
                'name' => 'transactions_fk_article',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->addForeignKey(['product_id'], 'products', ['id'], [
                'name' => 'transactions_fk_product',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->addForeignKey(['employee_id'], 'employees', ['id'], [
                'name' => 'transactions_fk_employee',
                'delete' => 'SET NULL',
                'update' => 'CASCADE',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('transactions')
            ->dropForeignKey(['article_id'])
            ->dropForeignKey(['product_id'])
            ->dropForeignKey(['employee_id'])
            ->dropIndex(['article_id'])
            ->dropIndex(['product_id'])
            ->dropIndex(['employee_id'])
            ->dropColumn('article_id')
            ->dropColumn('product_id')
            ->dropColumn('employee_id')
            ->update();

        $this->table('articles')->drop();
    }
}
