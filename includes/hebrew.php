<?php
/**
 * Hebrew for the plugin's admin screens, built in (owner, 2026-11-23: Hebrew and English at least). A translation from
 * translate.wordpress.org, when there is one, wins: this fills in only a string still in English.
 *
 * @package Glinzy
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'gettext_glinzy', 'glinzy_hebrew', 10, 2 );

/**
 * The Hebrew of one of the plugin's strings, when WordPress shows admin in Hebrew and has no translation of its own.
 *
 * @param string $translation What WordPress has for it.
 * @param string $text        The English string.
 * @return string
 */
function glinzy_hebrew( $translation, $text ) {
	if ( $translation !== $text || 'he' !== substr( determine_locale(), 0, 2 ) ) {
		return $translation;
	}
	static $he = null;
	if ( null === $he ) {
		$he = array(
			'Status'                                    => 'מצב',
			'Plugin settings'                           => 'הגדרות התוסף',
			'Connection'                                => 'חיבור',
			'Connected'                                 => 'מחובר',
			'Paused'                                    => 'מושהה',
			'Not connected'                             => 'לא מחובר',
			'The button shows on your product pages.' => 'הכפתור מופיע בדפי המוצר שלכם.',
			'Glinzy paused the button on your store. Open Glinzy to see why.' => 'Glinzy השהה את הכפתור בחנות. פתחו את Glinzy כדי לראות למה.',
			'Glinzy did not answer. Try again in a minute.' => 'Glinzy לא ענה. נסו שוב בעוד דקה.',
			'Glinzy no longer knows this site. Connect it again:' => 'Glinzy כבר לא מכיר את האתר הזה. חברו אותו שוב:',
			'Products in Glinzy'                        => 'מוצרים ב-Glinzy',
			'Visualizations'                            => 'הדמיות',
			'Not known yet'                             => 'עוד לא ידוע',
			'%s visualizations this month'              => '%s הדמיות החודש',
			'%1$s of %2$s trial visualizations'         => '%1$s מתוך %2$s הדמיות ניסיון',
			'%1$s of %2$s visualizations this month'    => '%1$s מתוך %2$s הדמיות החודש',
			'Open Glinzy'                               => 'פתיחת Glinzy',
			'Glinzy opens in a new tab, signed in as you: products, design, analytics, settings and your plan. Keep this WordPress tab open while you work there.' => 'Glinzy נפתח בלשונית חדשה, כשאתם כבר מחוברים: מוצרים, עיצוב, נתונים, הגדרות והתוכנית שלכם. השאירו את הלשונית הזאת של וורדפרס פתוחה בזמן העבודה שם.',
			'Glinzy: see it in your room'               => 'Glinzy: לראות את זה אצלכם בבית',
			'Shoppers take a photo of their room and see your product in it, at its real size. The button appears under "Add to cart" on every product page. Every site starts with a free trial of 30 visualizations.' => 'הקונים מצלמים את החדר שלהם ורואים בו את המוצר שלכם, בגודל האמיתי. הכפתור מופיע מתחת ל"הוספה לסל" בכל דף מוצר. כל אתר מתחיל בתקופת ניסיון חינם של 30 הדמיות.',
			'I agree to share this store\'s product catalog (names, descriptions, images, prices and dimensions) and, for orders with a product added from the Glinzy window, those products, their amounts, the order\'s total and its status (never the customer\'s details) with Glinzy, under its <a href="%1$s" target="_blank" rel="noopener">terms of use</a> and <a href="%2$s" target="_blank" rel="noopener">privacy notice</a>.' => 'אני מסכים/ה לשתף עם Glinzy את קטלוג המוצרים של החנות (שמות, תיאורים, תמונות, מחירים ומידות) ובהזמנות עם מוצר שנוסף מחלון Glinzy, את המוצרים האלה, הסכומים שלהם, סכום ההזמנה ואת הסטטוס שלה (אף פעם לא פרטי הלקוח), לפי <a href="%1$s" target="_blank" rel="noopener">תנאי השימוש</a> ו<a href="%2$s" target="_blank" rel="noopener">הודעת הפרטיות</a> שלו.',
			'Connect to Glinzy'                         => 'חיבור ל-Glinzy',
			'Please agree to share your product catalog with Glinzy first.' => 'קודם צריך להסכים לשתף את קטלוג המוצרים עם Glinzy.',
			'Chat bubble'                               => 'בועת צ׳אט',
			'Show a round button on every page that opens the design assistant with your whole catalog.' => 'הצגת כפתור עגול בכל עמוד, שפותח את עוזר העיצוב עם כל הקטלוג שלכם.',
			'Its text and colour are set in Glinzy, under Design.' => 'הטקסט והצבע שלו נקבעים ב-Glinzy, בעיצוב.',
			"Open the chat on a shopper's first visit" => "פתיחת הצ׳אט בביקור הראשון של לקוח",
			"On a computer the chat opens once by itself. On a phone the chat button wobbles once. Shoppers who already used Glinzy don't see it." => "במחשב הצ׳אט נפתח מעצמו פעם אחת. בטלפון כפתור הצ׳אט מתנדנד פעם אחת. לקוחות שכבר השתמשו ב-Glinzy לא יראו את זה.",
			'Save'                                      => 'שמירה',
			'Disconnect'                                => 'ניתוק',
			'The button leaves your store at once. Deleting the plugin also deletes everything Glinzy holds for this site.' => 'הכפתור יורד מהחנות מיד. מחיקת התוסף מוחקת גם את כל מה ש-Glinzy שומר על האתר הזה.',
			'Disconnect from Glinzy'                    => 'ניתוק מ-Glinzy',
			'You are not allowed to do this.'           => 'אין לכם הרשאה לעשות את זה.',
			'Glinzy needs your site to use https.'      => 'Glinzy צריך שהאתר שלכם יעבוד ב-https.',
			'Could not reach Glinzy. Try again in a minute.' => 'לא הצלחנו להגיע ל-Glinzy. נסו שוב בעוד דקה.',
			'Glinzy could not connect this site (%s).'  => 'Glinzy לא הצליח לחבר את האתר הזה (%s).',
		);
	}
	return isset( $he[ $text ] ) ? $he[ $text ] : $translation;
}
