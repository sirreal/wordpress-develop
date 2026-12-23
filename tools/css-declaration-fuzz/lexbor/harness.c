/*
 * Reads CSS with Lexbor for the CSS declaration fuzzer.
 *
 * With --commit, prints the Lexbor commit it was built from.
 *
 * Otherwise it answers requests until stdin closes. A request is one byte for
 * its kind, a little-endian uint32 byte length and that many bytes of CSS. A
 * response is a length and that many bytes, one line per item with
 * tab-separated fields:
 *
 * - `T`, tokens: type, byte offset, byte length, value, number, is_float,
 *   have_sign. The value is hexadecimal bytes, or a decimal code point for a
 *   delim.
 * - `D`, declarations: byte offsets of the start and end of the name, then of
 *   the value, and whether the declaration is important.
 */

#include <lexbor/css/css.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static char *out;
static size_t out_length, out_size;

static void reserve(size_t extra)
{
    if (out_length + extra <= out_size) {
        return;
    }
    out_size = (out_length + extra) * 2;
    out = realloc(out, out_size);
    if (out == NULL) {
        exit(3);
    }
}

static void put_token(const unsigned char *css, const lxb_css_syntax_token_t *token)
{
    static const char hex[] = "0123456789abcdef";
    const lxb_css_syntax_token_base_t *base = lxb_css_syntax_token_base(token);
    const lxb_css_syntax_token_string_t *string = NULL;
    const lxb_css_syntax_token_number_t *number = NULL;

    reserve(256);
    out_length += (size_t) snprintf(out + out_length, 128, "%s\t%td\t%zu\t",
                                    (const char *) lxb_css_syntax_token_type_name(token),
                                    base->begin - css, base->length);

    switch (token->type) {
        case LXB_CSS_SYNTAX_TOKEN_IDENT:
        case LXB_CSS_SYNTAX_TOKEN_FUNCTION:
        case LXB_CSS_SYNTAX_TOKEN_AT_KEYWORD:
        case LXB_CSS_SYNTAX_TOKEN_HASH:
        case LXB_CSS_SYNTAX_TOKEN_STRING:
        case LXB_CSS_SYNTAX_TOKEN_URL:
        case LXB_CSS_SYNTAX_TOKEN_COMMENT:
            string = lxb_css_syntax_token_string(token);
            break;
        case LXB_CSS_SYNTAX_TOKEN_DIMENSION:
            string = lxb_css_syntax_token_dimension_string(token);
            number = lxb_css_syntax_token_number(token);
            break;
        case LXB_CSS_SYNTAX_TOKEN_NUMBER:
        case LXB_CSS_SYNTAX_TOKEN_PERCENTAGE:
            number = lxb_css_syntax_token_number(token);
            break;
        case LXB_CSS_SYNTAX_TOKEN_DELIM:
            out_length += (size_t) snprintf(out + out_length, 16, "%u",
                                            (unsigned) lxb_css_syntax_token_delim_char(token));
            break;
        default:
            break;
    }

    if (string != NULL) {
        reserve(string->length * 2 + 128);
        for (size_t i = 0; i < string->length; i++) {
            out[out_length++] = hex[string->data[i] >> 4];
            out[out_length++] = hex[string->data[i] & 15];
        }
    }
    if (number != NULL) {
        out_length += (size_t) snprintf(out + out_length, 64, "\t%.17g\t%d\t%d",
                                        number->num, number->is_float, number->have_sign);
    }
    out[out_length++] = '\n';
}

static int put_tokens(const unsigned char *css, size_t length)
{
    lxb_css_syntax_tokenizer_t *tokenizer = lxb_css_syntax_tokenizer_create();

    if (lxb_css_syntax_tokenizer_init(tokenizer) != LXB_STATUS_OK) {
        return 3;
    }

    tokenizer->with_comment = true;
    lxb_css_syntax_tokenizer_buffer_set(tokenizer, css, length);

    for (;;) {
        const lxb_css_syntax_token_t *token = lxb_css_syntax_token(tokenizer);

        if (token == NULL) {
            return 4;
        }
        if (token->type == LXB_CSS_SYNTAX_TOKEN__EOF || token->type == LXB_CSS_SYNTAX_TOKEN__END) {
            break;
        }
        put_token(css, token);
        lxb_css_syntax_token_consume(tokenizer);
    }

    lxb_css_syntax_tokenizer_destroy(tokenizer);
    return 0;
}

static int put_declarations(const unsigned char *css, size_t length)
{
    lxb_css_memory_t *memory = lxb_css_memory_create();
    lxb_css_parser_t *parser = lxb_css_parser_create();
    lxb_css_rule_declaration_list_t *list;

    if (lxb_css_memory_init(memory, 128) != LXB_STATUS_OK
        || lxb_css_parser_init(parser, NULL) != LXB_STATUS_OK)
    {
        return 3;
    }

    lxb_css_parser_memory_set(parser, memory);
    list = lxb_css_declaration_list_parse(parser, css, length);
    if (list == NULL) {
        return 4;
    }

    for (const lxb_css_rule_t *rule = list->first; rule != NULL; rule = rule->next) {
        const lxb_css_rule_declaration_t *declaration = (const lxb_css_rule_declaration_t *) rule;
        const lxb_css_rule_declaration_offset_t *offset = &declaration->offset;

        if (rule->type != LXB_CSS_RULE_DECLARATION) {
            return 6;
        }
        reserve(128);
        out_length += (size_t) snprintf(out + out_length, 128, "%zu\t%zu\t%zu\t%zu\t%d\n",
                                        offset->name_begin, offset->name_end,
                                        offset->value_begin, offset->value_end,
                                        declaration->important);
    }

    lxb_css_memory_destroy(memory, true);
    lxb_css_parser_destroy(parser, true);
    return 0;
}

static int write_response(void)
{
    unsigned char size[4];

    for (int i = 0; i < 4; i++) {
        size[i] = (unsigned char) (out_length >> (8 * i));
    }
    return fwrite(size, 1, 4, stdout) == 4
           && fwrite(out, 1, out_length, stdout) == out_length
           && fflush(stdout) == 0;
}

int main(int argc, char **argv)
{
    unsigned char header[5];

    if (argc == 2 && strcmp(argv[1], "--commit") == 0) {
        puts(LEXBOR_COMMIT);
        return 0;
    }

    reserve(4096);
    while (fread(header, 1, 5, stdin) == 5) {
        size_t length = header[1] | (size_t) header[2] << 8 | (size_t) header[3] << 16 | (size_t) header[4] << 24;
        /* An exact allocation, so that a sanitizer build detects reads past the end. */
        unsigned char *css = malloc(length > 0 ? length : 1);
        int error;

        if (css == NULL || fread(css, 1, length, stdin) != length) {
            return 3;
        }

        out_length = 0;
        error = header[0] == 'D' ? put_declarations(css, length) : put_tokens(css, length);
        if (error != 0) {
            return error;
        }
        if (!write_response()) {
            return 5;
        }
        free(css);
    }

    return 0;
}
