<?php

namespace Database\Seeders\Curriculum\Syllabi;

/**
 * The syllabi of the university's own courses, which every department
 * teaches its students in its own sections: Arabic, English and the four
 * electives. Business English is the business faculty's Technical English.
 *
 * As in every syllabus here: key => ['theory' => topics, 'lab' => topics],
 * each topic «Arabic | English», in the order taught, fifteen to a part.
 */
final class UniversitySyllabi
{
    public const SYLLABI = [
        // Arabic Language
        'university.91' => [
            'theory' => [
                'مكانة اللغة العربية وخصائصها | The Arabic language: its standing and features',
                'الجملة الاسمية والجملة الفعلية | Nominal and verbal sentences',
                'المرفوعات: المبتدأ والخبر والفاعل ونائبه | The nominative: subject, predicate and agent',
                'المنصوبات: المفاعيل والحال والتمييز | The accusative: objects, circumstantial and specifying nouns',
                'المجرورات وحروف الجر والإضافة | The genitive: prepositions and the construct state',
                'الأفعال الصحيحة والمعتلة وتصريفها | Sound and weak verbs and their conjugation',
                'العدد والمعدود | Numbers and the counted noun',
                'الهمزة ومواضع كتابتها | The hamza and where it is written',
                'علامات الترقيم وبناء الفقرة | Punctuation and building a paragraph',
                'الأخطاء اللغوية الشائعة وتصويبها | Common language errors and their correction',
                'قراءة النص العلمي وتلخيصه | Reading and summarising a scientific text',
                'كتابة التقرير الأكاديمي | Writing an academic report',
                'المراسلات الرسمية والطلبات | Official letters and applications',
                'المصطلح العلمي والتعريب | Scientific terminology and Arabisation',
                'فن الإلقاء ونصوص مختارة من الأدب العربي | The art of delivery and selected Arabic literary texts',
            ],
        ],
        // English Language 1
        'university.92' => [
            'theory' => [
                'التعارف والمعلومات الشخصية: فعل الكينونة | Introductions and personal information: the verb "to be"',
                'الحياة اليومية: المضارع البسيط | Daily routines: the present simple',
                'الأسماء المعدودة وغير المعدودة وأدوات التعريف | Countable and uncountable nouns and articles',
                'ما يجري الآن: المضارع المستمر | What is happening now: the present continuous',
                'الماضي البسيط والأفعال الشاذة | The past simple and irregular verbs',
                'قراءة نصوص قصيرة: الفكرة الرئيسة والتفاصيل | Reading short texts: main idea and details',
                'المقارنة: صيغ التفضيل | Comparatives and superlatives',
                'الخطط والتوقعات: will وgoing to | Plans and predictions: will and going to',
                'الاستماع إلى حوارات يومية | Listening to everyday conversations',
                'الأفعال المساعدة: can وmust وshould | Modal verbs: can, must and should',
                'حروف الجر للزمان والمكان | Prepositions of time and place',
                'كتابة الجملة والفقرة القصيرة | Writing sentences and a short paragraph',
                'المضارع التام والحديث عن الخبرات | The present perfect and talking about experience',
                'وصف الأماكن والأشخاص | Describing places and people',
                'مفردات الحياة الجامعية وبناء الكلمات | Campus vocabulary and word formation',
            ],
        ],
        // English Language 2
        'university.93' => [
            'theory' => [
                'مراجعة الأزمنة واستعمالاتها | Review of tenses and their uses',
                'الجمل الشرطية بأنواعها | Conditional sentences',
                'المبني للمجهول | The passive voice',
                'الكلام المنقول | Reported speech',
                'الجمل الموصولة | Relative clauses',
                'استراتيجيات القراءة: التصفح والمسح | Reading strategies: skimming and scanning',
                'استنتاج معاني المفردات من السياق | Inferring the meaning of words from context',
                'بنية الفقرة: الجملة المحورية والجمل الداعمة | Paragraph structure: topic and supporting sentences',
                'أدوات الربط والتماسك | Linking words and cohesion',
                'كتابة مقال الرأي | Writing an opinion essay',
                'كتابة مقال المقارنة | Writing a compare-and-contrast essay',
                'المحادثة: إبداء الرأي والموافقة والاعتراض | Conversation: giving opinions, agreeing and disagreeing',
                'تدوين الملاحظات أثناء الاستماع إلى محاضرة | Taking notes while listening to a lecture',
                'العرض الشفهي القصير | Giving a short oral presentation',
                'كتابة البريد الإلكتروني الرسمي | Writing a formal email',
            ],
        ],
        // Communication and Presentation Skills
        'university.94' => [
            'theory' => [
                'مفهوم الاتصال وعناصره ونماذجه | Communication: its elements and models',
                'الاتصال اللفظي وغير اللفظي | Verbal and non-verbal communication',
                'الإصغاء الفعّال | Active listening',
                'معوقات الاتصال وطرق تجاوزها | Barriers to communication and how to overcome them',
                'التواصل داخل الفريق وأدوار أعضائه | Communication in a team and its members\' roles',
                'إدارة الخلاف والحوار البنّاء | Managing disagreement and constructive dialogue',
                'التواصل الكتابي في بيئة العمل | Written communication at work',
                'التخطيط للعرض: الهدف والجمهور والرسالة | Planning a presentation: purpose, audience and message',
                'بناء محتوى العرض وتسلسله | Structuring the content of a presentation',
                'تصميم الشرائح والوسائل البصرية | Designing slides and visual aids',
                'لغة الجسد والصوت أمام الجمهور | Body language and voice before an audience',
                'التغلب على رهبة الإلقاء | Overcoming stage fright',
                'إدارة الأسئلة والنقاش | Handling questions and discussion',
                'مهارات مقابلة العمل | Job interview skills',
                'التواصل الرقمي والاجتماعات عن بعد | Digital communication and remote meetings',
            ],
        ],
        // Technical English
        'university.95' => [
            'theory' => [
                'لغة العلوم والهندسة: سماتها وأساليبها | The language of science and engineering',
                'المصطلحات الهندسية وبنية الكلمة: السوابق واللواحق | Engineering terms: prefixes and suffixes',
                'وصف الأشكال والأبعاد والمواد | Describing shapes, dimensions and materials',
                'وصف آلية العمل والعمليات | Describing how things work and processes',
                'التعليمات وأدلة الاستخدام | Instructions and user manuals',
                'قراءة المواصفات الفنية وصحائف البيانات | Reading specifications and data sheets',
                'وصف الرسوم البيانية والجداول | Describing graphs, charts and tables',
                'السبب والنتيجة والمقارنة في النص التقني | Cause, effect and comparison in technical writing',
                'قراءة الورقة العلمية: الملخص والمقدمة | Reading a research paper: abstract and introduction',
                'كتابة التقرير التقني وأقسامه | Writing a technical report and its sections',
                'كتابة المقترح التقني | Writing a technical proposal',
                'الاقتباس والتوثيق وتجنب الانتحال | Citing, referencing and avoiding plagiarism',
                'التواصل المهني: الاجتماعات ومحاضرها | Professional communication: meetings and minutes',
                'العرض التقني الشفهي | Giving a technical presentation',
                'السيرة الذاتية ورسالة التقديم للوظيفة | The CV and the cover letter',
            ],
        ],
        // Business English (the business faculty's Technical English)
        'university.95.business' => [
            'theory' => [
                'لغة الأعمال: المفردات الأساسية | The language of business: core vocabulary',
                'الشركات وهياكلها التنظيمية | Companies and their organisation',
                'المراسلات التجارية: الرسائل والبريد الإلكتروني | Business correspondence: letters and emails',
                'الاستفسارات وعروض الأسعار والطلبيات | Enquiries, quotations and orders',
                'الشكاوى والرد عليها | Complaints and replies',
                'الاتصال الهاتفي وتدوين الرسائل | Telephoning and taking messages',
                'الاجتماعات: إدارتها والمشاركة فيها ومحاضرها | Meetings: chairing, taking part and minutes',
                'التفاوض: العبارات والأساليب | Negotiating: language and strategies',
                'العروض التقديمية في العمل | Business presentations',
                'وصف الاتجاهات والأرقام | Describing trends and figures',
                'لغة التسويق والإعلان | The language of marketing and advertising',
                'لغة المال والمحاسبة | The language of finance and accounting',
                'كتابة التقارير الإدارية | Writing business reports',
                'التوظيف: الإعلان والسيرة الذاتية والمقابلة | Recruitment: job ads, CVs and interviews',
                'التواصل بين الثقافات في الأعمال | Cross-cultural communication in business',
            ],
        ],
        // Professional Ethics and Legislation
        'university.96' => [
            'theory' => [
                'مفهوم الأخلاق المهنية ومصادرها | Professional ethics: concept and sources',
                'النظريات الأخلاقية واتخاذ القرار | Ethical theories and decision making',
                'مدونات السلوك المهني والنقابات | Codes of conduct and professional bodies',
                'المسؤولية المهنية تجاه المجتمع والبيئة | Professional responsibility to society and the environment',
                'السلامة العامة والمخاطر في العمل المهني | Public safety and risk in professional work',
                'تضارب المصالح والنزاهة | Conflicts of interest and integrity',
                'السرية والخصوصية وحماية البيانات | Confidentiality, privacy and data protection',
                'الملكية الفكرية: حق المؤلف وبراءات الاختراع | Intellectual property: copyright and patents',
                'العلامات التجارية والأسرار التجارية | Trademarks and trade secrets',
                'العقود: أركانها وأنواعها | Contracts: their elements and kinds',
                'قانون العمل وحقوق العاملين | Labour law and workers\' rights',
                'المسؤولية المدنية والتعويض | Civil liability and compensation',
                'الجرائم الإلكترونية وتشريعاتها | Cybercrime and its legislation',
                'الفساد والرشوة وسبل مكافحتها | Corruption and bribery and how they are fought',
                'دراسات حالة في الأخلاقيات المهنية | Case studies in professional ethics',
            ],
        ],
        // Entrepreneurship
        'university.97' => [
            'theory' => [
                'ريادة الأعمال: المفهوم والأهمية وسمات الرائد | Entrepreneurship: concept, importance and the entrepreneur',
                'توليد الأفكار والإبداع | Generating ideas and creativity',
                'تقييم الفرص ودراسة الجدوى الأولية | Evaluating opportunities and preliminary feasibility',
                'فهم العميل ومشكلته | Understanding the customer and their problem',
                'نموذج العمل التجاري | The business model canvas',
                'عرض القيمة وتجزئة السوق | Value proposition and market segmentation',
                'المنتج الأولي القابل للتجربة | The minimum viable product and experimentation',
                'تحليل المنافسين والميزة التنافسية | Competitor analysis and competitive advantage',
                'خطة التسويق للمشروع الناشئ | A marketing plan for a start-up',
                'الخطة المالية: التكاليف والإيرادات ونقطة التعادل | The financial plan: costs, revenues and break-even',
                'مصادر التمويل: الذاتي والمستثمرون والقروض | Funding: own means, investors and loans',
                'الشكل القانوني للمشروع وتسجيله | The venture\'s legal form and registration',
                'فريق التأسيس وإدارة النمو | The founding team and managing growth',
                'خطة العمل وعرضها على المستثمرين | The business plan and pitching to investors',
                'حاضنات الأعمال وريادة الأعمال الاجتماعية | Incubators and social entrepreneurship',
            ],
        ],
        // History of Arab Science
        'university.98' => [
            'theory' => [
                'العلم في الحضارة العربية الإسلامية: نشأته وعوامل ازدهاره | Science in Arab-Islamic civilisation: its rise and flourishing',
                'حركة الترجمة وبيت الحكمة | The translation movement and the House of Wisdom',
                'الخوارزمي ونشأة علم الجبر | Al-Khwarizmi and the birth of algebra',
                'الأرقام الهندية العربية وعلم الحساب | Hindu-Arabic numerals and arithmetic',
                'علم المثلثات عند البتاني والبيروني | Trigonometry with al-Battani and al-Biruni',
                'الفلك والمراصد والأزياج | Astronomy, observatories and astronomical tables',
                'ابن الهيثم وعلم البصريات | Ibn al-Haytham and optics',
                'الطب عند الرازي وابن سينا | Medicine with al-Razi and Ibn Sina',
                'البيمارستانات وعلم الصيدلة | Hospitals and pharmacy',
                'الكيمياء عند جابر بن حيان | Chemistry with Jabir ibn Hayyan',
                'الهندسة الميكانيكية: الجزري وبنو موسى | Mechanical engineering: al-Jazari and the Banu Musa',
                'العمارة والري وهندسة المياه | Architecture, irrigation and water engineering',
                'الجغرافيا والخرائط: الإدريسي وابن بطوطة | Geography and maps: al-Idrisi and Ibn Battuta',
                'المنهج التجريبي عند العلماء العرب | The experimental method of Arab scholars',
                'انتقال العلوم العربية إلى أوروبا | How Arab science reached Europe',
            ],
        ],
        // English Language 3 (2019 plans)
        'university.85' => [
            'theory' => [
                'قراءة النصوص العلمية المبسطة | Reading simplified scientific texts',
                'مفردات العلوم العامة | General science vocabulary',
                'التعريف والتصنيف في النص العلمي | Definition and classification in scientific texts',
                'وصف العمليات والتجارب | Describing processes and experiments',
                'الفقرة: الجملة المحورية والتفاصيل الداعمة | The paragraph: topic sentence and supporting details',
                'فقرة الوصف | The descriptive paragraph',
                'فقرة السرد والتسلسل الزمني | The narrative paragraph and chronology',
                'فقرة السبب والنتيجة | The cause-and-effect paragraph',
                'فقرة المقارنة | The comparison paragraph',
                'من الفقرة إلى المقال: المقدمة والخاتمة | From paragraph to essay: introduction and conclusion',
                'المقال القصير ذو الفقرات الخمس | The five-paragraph essay',
                'إعادة الصياغة والتلخيص | Paraphrasing and summarising',
                'تحرير النص ومراجعته | Editing and revising a text',
                'قراءة الأخبار العلمية والتقارير القصيرة | Reading science news and short reports',
                'كتابة ملخص لمقال علمي | Writing a summary of a scientific article',
            ],
        ],
    ];
}
