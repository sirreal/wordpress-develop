<?php
/**
 * Deliberate parser defects for `seeded-defects.php`.
 *
 * Each entry is a file, an anchor, a search string and its replacement. The
 * first occurrence of the search string after the anchor is replaced.
 */
$processor = 'class-wp-html-processor.php';
$tag       = 'class-wp-html-tag-processor.php';
$open      = 'class-wp-html-open-elements.php';
$decoder   = 'class-wp-html-decoder.php';
$doctype   = 'class-wp-html-doctype-info.php';

return array(
	// Insertion modes.
	'head-noscript-bgsound'         => array( $processor, 'function step_in_head_noscript', "case '+BGSOUND':", "case '+NONE':" ),
	'after-head-whitespace'         => array( $processor, 'function step_after_head', 'if ( parent::TEXT_IS_WHITESPACE ===', 'if ( false ===' ),
	'table-nul-text'                => array( $processor, 'function step_in_table()', 'if ( parent::TEXT_IS_NULL_SEQUENCE ===', 'if ( false ===' ),
	'table-hidden-input-case'       => array( $processor, 'function step_in_table()', "'hidden' !== strtolower( \$type_attribute )", "'hidden' !== \$type_attribute" ),
	'table-caption-marker'          => array( $processor, 'function step_in_table()', '$this->state->active_formatting_elements->insert_marker();', '' ),
	'caption-clear-marker'          => array( $processor, 'function step_in_caption()', '$this->state->active_formatting_elements->clear_up_to_last_marker();', '' ),
	'column-group-in-template'      => array( $processor, 'in_column_group_anything_else:', "if ( ! \$this->state->stack_of_open_elements->current_node_is( 'COLGROUP' ) )", 'if ( false )' ),
	'row-cell-marker'               => array( $processor, 'function step_in_row()', '$this->state->active_formatting_elements->insert_marker();', '' ),
	'cell-scope'                    => array( $processor, 'function step_in_cell()', 'has_element_in_table_scope( $tag_name )', 'has_element_in_scope( $tag_name )' ),
	'template-row-mode'             => array( $processor, 'function step_in_template()', "case '+TR':", "case '+NONE':" ),
	'template-column-mode'          => array( $processor, 'function step_in_template()', "case '+COL':", "case '+NONE':" ),
	'reset-mode-caption'            => array( $processor, 'function reset_insertion_mode_appropriately()', "case 'CAPTION':", "case 'NONE':" ),
	'reset-mode-namespace'          => array( $processor, 'function reset_insertion_mode_appropriately()', "if ( 'html' !== \$node->namespace )", 'if ( false )' ),
	'after-frameset-noframes'       => array( $processor, 'function step_after_frameset()', "case '+NOFRAMES':", "case '+NONE':" ),

	// Scopes and implied end tags.
	'scope-marquee'                 => array( $open, 'function has_element_in_scope(', "'MARQUEE',", '' ),
	'scope-select'                  => array( $open, 'function has_element_in_scope(', "'SELECT',", '' ),
	'list-scope-ol'                 => array( $open, 'function has_element_in_list_item_scope(', "'OL',", '' ),
	'table-scope-template'          => array( $open, 'function has_element_in_table_scope(', "'TEMPLATE',", '' ),
	'button-scope-push-mathml'      => array( $open, 'function after_element_push(', "case 'math MI':", "case 'math NONE':" ),
	'button-scope-push-button'      => array( $open, 'function after_element_push(', "case 'BUTTON':", "case 'NONE':" ),
	'implied-end-rtc'               => array( $processor, 'function generate_implied_end_tags(', "'RTC',", '' ),
	'special-search'                => array( $processor, 'function is_special(', "'SEARCH' === \$tag_name ||", '' ),

	// Formatting elements.
	'anchor-marker'                 => array( $processor, "case '+A':", "case 'marker':", "case 'none':" ),
	'nobr-scope'                    => array( $processor, "case '+NOBR':", "has_element_in_scope( 'NOBR' )", "contains( 'NOBR' )" ),
	'adoption-marker'               => array( $processor, 'function run_adoption_agency_algorithm()', "if ( 'marker' === \$item->node_name )", 'if ( false )' ),
	'adoption-scope'                => array( $processor, 'function run_adoption_agency_algorithm()', 'if ( ! $this->state->stack_of_open_elements->has_element_in_scope( $formatting_element->node_name ) )', 'if ( false )' ),
	'object-end-marker'             => array( $processor, "case '-OBJECT':", '$this->state->active_formatting_elements->clear_up_to_last_marker();', '' ),
	'any-end-tag-namespace'         => array( $processor, 'function in_body_any_other_end_tag()', "'html' === \$node->namespace && ", '' ),
	'any-end-tag-special'           => array( $processor, 'function in_body_any_other_end_tag()', 'if ( self::is_special( $node ) )', 'if ( false )' ),

	// Foreign content.
	'foreign-font-size'             => array( $processor, 'function step_in_foreign_content()', "null !== \$this->get_attribute( 'size' )", 'false' ),
	'foreign-breakout-ruby'         => array( $processor, 'function step_in_foreign_content()', "case '+RUBY':", "case '+NONE':" ),
	'foreign-end-p'                 => array( $processor, 'function step_in_foreign_content()', "case '-P':", "case '-NONE':" ),
	'mathml-text-mtext'             => array( $processor, 'function is_mathml_integration_point()', "'MTEXT' === \$tag_name", 'false' ),
	'annotation-xml-case'           => array( $processor, 'function is_html_integration_point()', "0 === strcasecmp( \$encoding, 'text/html' )", "'text/html' === \$encoding" ),
	'svg-desc-integration'          => array( $processor, 'function is_html_integration_point()', "'DESC' === \$tag_name ||", '' ),
	'mathml-mglyph'                 => array( $processor, 'function step(', "'MGLYPH'", "'NONE'" ),
	'svg-tag-case'                  => array( $tag, 'function get_qualified_tag_name()', "case 'fedropshadow':", "case 'none':" ),
	'svg-attribute-case'            => array( $tag, 'function get_qualified_attribute_name(', "case 'stddeviation':", "case 'none':" ),
	'math-self-closing'             => array( $processor, "case '+MATH':", 'if ( $this->state->current_token->has_self_closing_flag )', 'if ( false )' ),

	// SELECT and FORM.
	'select-option-optgroup'        => array( $processor, "case '+OPTION':", "generate_implied_end_tags( 'OPTGROUP' )", 'generate_implied_end_tags()' ),
	'select-input'                  => array( $processor, "case '+INPUT':", "if ( \$this->state->stack_of_open_elements->has_element_in_scope( 'SELECT' ) )", 'if ( false )' ),
	'select-hr'                     => array( $processor, "case '+HR':", "if ( \$this->state->stack_of_open_elements->has_element_in_scope( 'SELECT' ) )", 'if ( false )' ),
	'form-pointer-template'         => array( $processor, "case '+FORM':", ' && ! $stack_contains_template', '' ),
	'form-end-pointer'              => array( $processor, "case '-FORM':", '$this->state->form_element = null;', '' ),

	// Frameset-ok. The first makes FRAMESET unsupported, the second ignores it.
	'frameset-ok-list-item'         => array( $processor, "case '+LI':", '$this->state->frameset_ok = false;', '' ),
	'frameset-ok-param'             => array( $processor, "case '+PARAM':", '$this->insert_html_element( $this->state->current_token );', '$this->insert_html_element( $this->state->current_token ); $this->state->frameset_ok = false;' ),

	// Text.
	'body-nul-text'                 => array( $processor, 'function step_in_body()', 'if ( parent::TEXT_IS_NULL_SEQUENCE ===', 'if ( false ===' ),
	'listing-newline'               => array( $tag, 'function base_class_next_token()', "'LISTING' === \$tag_name", 'false' ),
	'text-carriage-return'          => array( $tag, 'function get_modifiable_text()', '$text = str_replace( "\r", "\n", $text );', '' ),

	// Tokenizer.
	'comment-bang-end'              => array( $tag, 'function parse_next_tag()', "'!' === \$html[ \$closer_at + 2 ]", 'false' ),
	'rcdata-end-solidus'            => array( $tag, 'function skip_rcdata(', "'/' !== \$c && ", '' ),
	'script-double-escape-end'      => array( $tag, "if ( 'double-escaped' === \$state && \$is_closing )", "\$state = 'escaped';", "\$state = 'unescaped';" ),
	'script-abrupt-comment'         => array( $tag, 'function skip_script_data()', "if ( \$at < \$doc_length && '>' === \$html[ \$at ] )", 'if ( false )' ),
	'script-comment-end'            => array( $tag, 'function skip_script_data()', "\$state = 'unescaped';\n				continue;", 'continue;' ),
	'attribute-leading-equals'      => array( $tag, 'function parse_next_attribute()', "'=' === \$this->html[ \$this->bytes_already_parsed ]\n", "false\n" ),
	'attribute-unquoted-form-feed'  => array( $tag, 'function parse_next_attribute()', 'strcspn( $this->html, "> \t\f\r\n", $value_start )', 'strcspn( $this->html, "> \t\r\n", $value_start )' ),
	'instruction-xml-case'          => array( $tag, 'function parse_next_tag()', "'xml', \$target_at, 3, true", "'xml', \$target_at, 3, false" ),
	'doctype-quirks-public'         => array( $doctype, 'function __construct', "'-//ietf//dtd html 3.2//'", "'-//none//'" ),
	'doctype-quirks-no-system'      => array( $doctype, 'function __construct', "'-//w3c//dtd html 4.01 frameset//'", "'-//none//'" ),

	// Character references.
	'reference-windows-1252'        => array( $decoder, 'function read_character_reference(', '$code_point >= 0x80 && $code_point <= 0x9F', 'false' ),
	'reference-attribute-equals'    => array( $decoder, 'function read_character_reference(', '0x3D === $follower_byte ||', '' ),
	'reference-attribute-digit'     => array( $decoder, 'function read_character_reference(', '( $follower_byte >= 0x30 && $follower_byte <= 0x39 ) ||', '' ),
	'reference-leading-zeros'       => array( $decoder, 'function read_character_reference(', "strspn( \$text, '0', \$digits_at )", '0' ),
	'reference-no-semicolon'        => array( $decoder, 'function read_character_reference(', "\$has_semicolon = \$after_digits < \$length && ';' === \$text[ \$after_digits ];", "\$has_semicolon = true;" ),

	// Added after the generator was tuned for the defects above.
	'implied-end-dt'                => array( $processor, 'function generate_implied_end_tags(', "'DT',", '' ),
	'special-plaintext'             => array( $processor, 'function is_special(', "'SUMMARY' === \$tag_name ||", '' ),
	'body-heading-h6'               => array( $processor, "case '+H1':", "case '+H6':", "case '+NONE':" ),
	'xmp-closes-p'                  => array( $processor, "case '+XMP':", "if ( \$this->state->stack_of_open_elements->has_p_in_button_scope() )", 'if ( false )' ),
	'mathml-text-mo'                => array( $processor, 'function is_mathml_integration_point()', "'MO' === \$tag_name", 'false' ),
	'foreign-breakout-tt'           => array( $processor, 'function step_in_foreign_content()', "case '+TT':", "case '+NONE':" ),
	'svg-tag-merge-node'            => array( $tag, 'function get_qualified_tag_name()', "case 'femergenode':", "case 'none':" ),
	'svg-attribute-gradient-units'  => array( $tag, 'function get_qualified_attribute_name(', "case 'gradientunits':", "case 'none':" ),
	'table-scope-html-th'           => array( $processor, 'function step_in_row()', "case '+TH':", "case '+NONE':" ),
	'foreign-self-closing-pop'      => array( $processor, 'function step_in_foreign_content()', 'if ( $this->state->current_token->has_self_closing_flag )', 'if ( false )' ),
	'reference-hex-upper'           => array( $decoder, 'function read_character_reference(', "|| 'X' === \$text[ \$digits_at ]", '' ),
	'button-scope-pop-foreign'      => array( $open, 'function after_element_pop(', "case 'svg FOREIGNOBJECT':", "case 'svg NONE':" ),
);
