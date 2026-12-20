<?php

/** Native checkout reservations must lock standard stock, not privately priced units. */
class Dardini_Batch_Product_Data_Store extends WC_Product_Data_Store_CPT {
    public function get_query_for_stock($productId) {
        global $wpdb;
        if (Dardini_Batch_Store::tracked($productId) && !Dardini_Batch_Store::$creatingOrder) {
            return $wpdb->prepare('SELECT remaining FROM ' . Dardini_Batch_Store::table('stock') . ' WHERE standard_product_id=%d', $productId);
        }
        return parent::get_query_for_stock($productId);
    }
}
