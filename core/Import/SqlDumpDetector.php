<?php
namespace Enix\Import;

use RuntimeException;

class SqlDumpDetector
{
    /** @return array{adapter_key:string,label:string,prefix:string,score:int,tables:array<int,string>} */
    public static function detect(SqlDumpSource $source): array
    {
        $signatures = [
            'woocommerce_sql' => ['label' => 'WooCommerce SQL', 'tables' => ['posts','postmeta','terms','term_taxonomy','term_relationships','woocommerce_attribute_taxonomies']],
            'wordpress_sql' => ['label' => 'WordPress SQL', 'tables' => ['posts','users','terms','term_taxonomy','term_relationships']],
            'dle' => ['label' => 'DataLife Engine', 'tables' => ['post','category','comments','users']],
            'joomla' => ['label' => 'Joomla', 'tables' => ['content','categories','users']],
            'drupal_sql' => ['label' => 'Drupal SQL', 'tables' => ['node_field_data','users_field_data','taxonomy_term_field_data']],
            'modx' => ['label' => 'MODX Revolution', 'tables' => ['site_content']],
            'instantcms' => ['label' => 'InstantCMS', 'tables' => ['content_items','content_categories','users']],
            'bitrix' => ['label' => '1С-Битрикс', 'tables' => ['b_iblock_element','b_iblock_section','b_user']],
            'typo3' => ['label' => 'TYPO3', 'tables' => ['pages','tt_content']],
            'opencart' => ['label' => 'OpenCart', 'tables' => ['product','product_description','category_description']],
            'prestashop' => ['label' => 'PrestaShop', 'tables' => ['product','product_lang','category_lang']],
            'phpbb' => ['label' => 'phpBB', 'tables' => ['forums','topics','posts','users']],
            'mybb' => ['label' => 'MyBB', 'tables' => ['forums','threads','posts','users']],
            'smf' => ['label' => 'SMF', 'tables' => ['boards','topics','messages','members']],
            'xenforo' => ['label' => 'XenForo', 'tables' => ['node','thread','post','user']],
            'invision' => ['label' => 'Invision Community', 'tables' => ['forums_forums','forums_topics','forums_posts','core_members']],
        ];
        $tables = $source->listTables(); $best = null;
        foreach ($signatures as $key => $signature) {
            $candidatePrefixes = [''];
            foreach ($tables as $table) foreach ($signature['tables'] as $base) {
                if ($table === $base) $candidatePrefixes[] = '';
                elseif (str_ends_with($table, '_' . $base)) $candidatePrefixes[] = substr($table, 0, -strlen($base));
            }
            foreach (array_unique($candidatePrefixes) as $prefix) {
                $score = 0;
                foreach ($signature['tables'] as $base) if (in_array($prefix . $base, $tables, true)) $score++;
                $ratio = $score / max(1, count($signature['tables']));
                if ($score < 1) continue;
                $row = ['adapter_key' => $key, 'label' => $signature['label'], 'prefix' => $prefix, 'score' => $score, 'ratio' => $ratio, 'tables' => $tables];
                if ($best === null || $row['ratio'] > $best['ratio'] || ($row['ratio'] === $best['ratio'] && $row['score'] > $best['score'])) $best = $row;
            }
        }
        if ($best === null || $best['score'] < 2) throw new RuntimeException('Не удалось надёжно определить CMS по структуре SQL-бэкапа. Выберите источник вручную и при необходимости укажите префикс таблиц.');
        unset($best['ratio']); return $best;
    }
}
