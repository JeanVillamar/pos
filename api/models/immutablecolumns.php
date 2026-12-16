<?php

/*=============================================
Columns written when the row is created and never updated afterwards. The
office of an invoice or credit note decides which business account emails it:
the generic CMS forms let any admin edit those tables, so the API refuses the
change whoever asks for it.
=============================================*/
class ImmutableColumns{

	const MAP = array(

		"invoices" => array("id_office_invoice"),
		"credit_notes" => array("id_office_credit_note")

	);

	static public function touched($table, $columns){

		// MySQL accepts any case in column names (and in table names on some setups)
		$columns = array_map("strtolower", array_map("strval", $columns));

		return count(array_intersect(self::MAP[strtolower((string)$table)] ?? array(), $columns)) > 0;

	}

}
