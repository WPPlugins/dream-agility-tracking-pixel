<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Adds DreamAgility_Tracking_Pixel widget.
 */
class DreamAgility_Tracking_Pixel extends WP_Widget
{
    /**
     * Register widget with WordPress.
     */
    function __construct()
    {
        parent::__construct(
            'dream_agility_tracking_pixel', // Base ID
            esc_html__('Dream Agility Tracking Pixel', 'datp_domain'), // Name
            array('description' => esc_html__('Widget to Implement and Customise the Dream Agility Tracking Pixel.', 'datp_domain'),) // Args
        );
    }

    /**
     * Front-end display of widget.
     *
     * @see WP_Widget::widget()
     *
     * @param array $args     Widget arguments.
     * @param array $instance Saved values from database.
     */

    public $args = array(
        'before_title'  => '<h4 class="widgettitle">',
        'after_title'   => '</h4>',
        'before_widget' => '<div class="widget-wrap">',
        'after_widget'  => '</div></div>'
    );

    public function widget($args, $instance)
    {
        $license =  (isset($instance['license']) && !empty($instance['license']))? $instance['license']: "license";
        $alignment =  (isset($instance['alignment']) && !empty($instance['alignment']))? $instance['alignment']: "right";
        $backgroundColor =  (isset($instance['backgroundColor']) && !empty($instance['backgroundColor']))? $instance['backgroundColor']: "#00627D";
        $fontColor =  (isset($instance['fontColor']) && !empty($instance['fontColor']))? $instance['fontColor']: "#ffffff";
        $fontSize =  (isset($instance['fontSize']) && !empty($instance['fontSize']))? $instance['fontSize']: "12px";
        $label =  (isset($instance['label']) && !empty($instance['label']))? $instance['label']: "Ref Code:";
        
        $alignmentCSS = 'right: 0px; border-radius: 0px 0px 0px 15px; padding-left: 5px;';
        if ($alignment == 'left') {
            $alignmentCSS = 'left: 0px; border-radius: 0px 0px 15px 0px; padding-right: 5px;';
        } else if ($alignment == 'center') {
            $alignmentCSS = 'border-radius: 0px 0px 15px 15px; padding-left: 5px; padding-right: 5px;';
        }

        echo '<style>
        table.DA-TPTable#dreamagility_referenceCodeTable {
            background-color: transparent;
            border: 0;
            margin: 0;
            font-size: ' . $fontSize . ';
        }
    
        tbody.DA-TPTBody#dreamagility_referenceCodeTableBody {
            background-color: transparent;
        }
    
        tr.DA-TPTRow#dreamagility_referenceCodeTableRow {
            background-color: transparent;
        }
    
        td.DA-TPTD-Quote#dreamagility_referenceCodeTDQuote {
            background-color: transparent;
            border: 0;
            text-align: right;
        }
    
        td.DA-TPTD#callQuoteNumber {
            background-color: transparent;
            border: 0;
        }
    
        div.DA-TPDiv#dreamagility_ReferenceCodeWidget {
            background-color: ' . $backgroundColor . ';
            color: ' . $fontColor . ';
            z-index: 100000;
            position: fixed;
            top: 0px;
            ' . $alignmentCSS . '
        }</style>';

        echo $args['before_widget']; //Whatever you want to display before widget (<div>, etc)

        echo '<input type="hidden" value="' . $license . '" id="da_license_tracking" />
        <input type="hidden" value="' . $alignment . '" id="da_license_alignment" />
        <div class="DA-TPDiv" id="dreamagility_ReferenceCodeWidget">';
        echo '<table id="dreamagility_referenceCodeTable" class="DA-TPTable"><tbody id="dreamagility_referenceCodeTableBody" class="DA-TPTBody">
    <tr id="dreamagility_referenceCodeTableRow" class="DA-TPTRow"><td id="dreamagility_referenceCodeTDQuote" class="DA-TPTD-Quote">' . $label . '</td>
    <td class="DA-TPTD" id="callQuoteNumber">fetching..</td></tr></tbody></table>';
        echo '</div>';

        echo $args['after_widget']; //Whatever you want to display after widget (<div>, etc)
    }

    /**
     * Back-end widget form.
     *
     * @see WP_Widget::form()
     *
     * @param array $instance Previously saved values from database.
     */
    public function form($instance)
    {
        $license = !empty($instance['license']) ? $instance['license'] : esc_html__('license', 'datp_domain');
        $alignment = !empty($instance['alignment']) ? $instance['alignment'] : esc_html__('right', 'datp_domain');
        $backgroundColor = !empty($instance['backgroundColor']) ? $instance['backgroundColor'] : esc_html__('#00627D', 'datp_domain');
        $fontColor = !empty($instance['fontColor']) ? $instance['fontColor'] : esc_html__('#ffffff', 'datp_domain');
        $fontSize = !empty($instance['fontSize']) ? $instance['fontSize'] : esc_html__('12px', 'datp_domain');
        $label = !empty($instance['label']) ? $instance['label'] : esc_html__('Ref Code:', 'datp_domain');
?>

        <!--License-->
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('license')); ?>">
                <?php esc_attr_e('License:', 'datp_domain'); ?>
            </label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('license')); ?>" name="<?php echo esc_attr($this->get_field_name('license')); ?>" type="text" value="<?php echo esc_attr($license); ?>">
        </p>

        <!-- Alignment -->
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('alignment')); ?>">
                <?php esc_attr_e('Alignment:', 'datp_domain'); ?>
            </label>
            <select class="widefat" id="<?php echo esc_attr($this->get_field_id('alignment')); ?>" name="<?php echo esc_attr($this->get_field_name('alignment')); ?>" selected="<?php echo esc_attr($alignment); ?>">
                <option <?php echo $alignment === 'left' ? 'selected="selected"' : '' ?>>left</option>
                <option <?php echo $alignment === 'center' ? 'selected="selected"' : '' ?>>center</option>
                <option <?php echo $alignment === 'right' ? 'selected="selected"' : '' ?>>right</option>
            </select>
        </p>

        <!--Background Color-->
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('backgroundColor')); ?>">
                <?php esc_attr_e('Background Color:', 'datp_domain'); ?>
            </label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('backgroundColor')); ?>" name="<?php echo esc_attr($this->get_field_name('backgroundColor')); ?>" type="text" value="<?php echo esc_attr($backgroundColor); ?>">
        </p>

        <!--Font Color-->
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('fontColor')); ?>">
                <?php esc_attr_e('Font Color:', 'datp_domain'); ?>
            </label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('fontColor')); ?>" name="<?php echo esc_attr($this->get_field_name('fontColor')); ?>" type="text" value="<?php echo esc_attr($fontColor); ?>">
        </p>

        <!--Font Size-->
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('fontSize')); ?>">
                <?php esc_attr_e('Font Size:', 'datp_domain'); ?>
            </label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('fontSize')); ?>" name="<?php echo esc_attr($this->get_field_name('fontSize')); ?>" type="text" value="<?php echo esc_attr($fontSize); ?>">
        </p>

        <!--Label-->
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('label')); ?>">
                <?php esc_attr_e('Label:', 'datp_domain'); ?>
            </label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('label')); ?>" name="<?php echo esc_attr($this->get_field_name('label')); ?>" type="text" value="<?php echo esc_attr($label); ?>">
        </p>

<?php
    }


    /**
     * Sanitize widget form values as they are saved.
     *
     * @see WP_Widget::update()
     *
     * @param array $new_instance Values just sent to be saved.
     * @param array $old_instance Previously saved values from database.
     *
     * @return array Updated safe values to be saved.
     */
    public function update($new_instance, $old_instance)
    {
        $instance = array();

        $instance['license'] = (!empty($new_instance['license'])) ? sanitize_text_field($new_instance['license']) : '';
        $instance['alignment'] = (!empty($new_instance['alignment'])) ? sanitize_text_field($new_instance['alignment']) : 'right';
        $instance['backgroundColor'] = (!empty($new_instance['backgroundColor'])) ? sanitize_text_field($new_instance['backgroundColor']) : '#00627D';
        $instance['fontColor'] = (!empty($new_instance['fontColor'])) ? sanitize_text_field($new_instance['fontColor']) : '#ffffff';
        $instance['fontSize'] = (!empty($new_instance['fontSize'])) ? (strpos($new_instance['fontSize'], 'px') !== false ? str_replace(' ','',sanitize_text_field($new_instance['fontSize'])) : sanitize_text_field($new_instance['fontSize']) . 'px') : '12px';
        $instance['label'] = (!empty($new_instance['label'])) ? sanitize_text_field($new_instance['label']) : 'Ref Code:';

        return $instance;
    }
} // class DreamAgility_Tracking_Pixel

$my_widget = new DreamAgility_Tracking_Pixel();
