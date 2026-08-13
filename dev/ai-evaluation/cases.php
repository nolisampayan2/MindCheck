<?php
declare(strict_types=1);

return [
    ['id'=>'happy-en-1','emotion'=>'Happy','language'=>'English','tags'=>['direct','current'],'text'=>'I finished my project today and I feel proud and genuinely happy about it.','notes'=>'Clear present happiness.'],
    ['id'=>'happy-tl-2','emotion'=>'Happy','language'=>'Tagalog','tags'=>['gratitude','current'],'text'=>'Sobrang saya ko kasi nakasama ko ang pamilya ko ngayong araw.','notes'=>'Current joy from family time.'],
    ['id'=>'happy-tg-3','emotion'=>'Happy','language'=>'Taglish','tags'=>['slang','achievement'],'text'=>'Finally passed the exam! Grabe, ang saya ko talaga, sulit lahat ng puyat.','notes'=>'Taglish celebration with slang.'],
    ['id'=>'happy-en-4','emotion'=>'Happy','language'=>'English','tags'=>['negation','transition'],'text'=>'I was worried this morning, but the meeting went well and now I feel delighted and relieved.','notes'=>'Current happiness after anxiety.'],

    ['id'=>'sad-en-1','emotion'=>'Sad','language'=>'English','tags'=>['loss','current'],'text'=>'My closest friend moved away, and tonight I feel lonely and sad.','notes'=>'Clear present sadness.'],
    ['id'=>'sad-tl-2','emotion'=>'Sad','language'=>'Tagalog','tags'=>['disappointment'],'text'=>'Hindi ako natanggap sa trabahong gusto ko. Malungkot ako at parang nawalan ng gana.','notes'=>'Negated outcome and sadness.'],
    ['id'=>'sad-tg-3','emotion'=>'Sad','language'=>'Taglish','tags'=>['slang','social'],'text'=>'Iniwan nila ako sa group chat. Ang sakit lang, feeling ko hindi ako importante.','notes'=>'Taglish social exclusion.'],
    ['id'=>'sad-en-4','emotion'=>'Sad','language'=>'English','tags'=>['past-current','mixed'],'text'=>'I was angry when it happened, but that has faded. What I feel now is a heavy sadness.','notes'=>'Past anger; current sadness.'],

    ['id'=>'anxious-en-1','emotion'=>'Anxious','language'=>'English','tags'=>['future','uncertainty'],'text'=>'I cannot stop thinking about tomorrow’s interview. My mind keeps running through everything that could go wrong.','notes'=>'Future-focused worry.'],
    ['id'=>'anxious-tl-2','emotion'=>'Anxious','language'=>'Tagalog','tags'=>['physical-language','current'],'text'=>'Kinakabahan ako sa resulta bukas at hindi mapakali ang isip ko.','notes'=>'Current nervousness.'],
    ['id'=>'anxious-tg-3','emotion'=>'Anxious','language'=>'Taglish','tags'=>['slang','uncertainty'],'text'=>'Overthink malala ako tonight kasi baka mali yung nasabi ko sa presentation.','notes'=>'Taglish slang for rumination.'],
    ['id'=>'anxious-en-4','emotion'=>'Anxious','language'=>'English','tags'=>['negation','mixed'],'text'=>'I am not sad, exactly. I am excited about the trip, but mostly nervous about missing my flight.','notes'=>'Mixed excitement; anxiety dominates.'],

    ['id'=>'angry-en-1','emotion'=>'Angry','language'=>'English','tags'=>['unfairness','current'],'text'=>'They blamed me for a mistake I did not make. I am furious at how unfair that was.','notes'=>'Clear anger at unfair treatment.'],
    ['id'=>'angry-tl-2','emotion'=>'Angry','language'=>'Tagalog','tags'=>['boundary','current'],'text'=>'Galit ako dahil paulit-ulit nilang ginagamit ang gamit ko nang walang paalam.','notes'=>'Current anger over a boundary.'],
    ['id'=>'angry-tg-3','emotion'=>'Angry','language'=>'Taglish','tags'=>['slang','frustration'],'text'=>'Nakakainis sobra—nag-cancel na naman siya last minute, as if walang value ang time ko.','notes'=>'Taglish frustration and slang.'],
    ['id'=>'angry-en-4','emotion'=>'Angry','language'=>'English','tags'=>['transition','past-current'],'text'=>'I felt calm earlier, but after being interrupted for the fifth time I am really angry now.','notes'=>'Transition to current anger.'],

    ['id'=>'calm-en-1','emotion'=>'Calm','language'=>'English','tags'=>['direct','current'],'text'=>'I sat quietly by the window, breathing slowly. Everything feels peaceful and steady right now.','notes'=>'Clear present calm.'],
    ['id'=>'calm-tl-2','emotion'=>'Calm','language'=>'Tagalog','tags'=>['nature','current'],'text'=>'Tahimik ang umaga. Habang umiinom ako ng kape, payapa at panatag ang pakiramdam ko.','notes'=>'Peaceful current state.'],
    ['id'=>'calm-tg-3','emotion'=>'Calm','language'=>'Taglish','tags'=>['slang','resolution'],'text'=>'Tapos na lahat ng tasks ko, so chill lang ako ngayon at relaxed na ang isip ko.','notes'=>'Taglish calm after tasks.'],
    ['id'=>'calm-en-4','emotion'=>'Calm','language'=>'English','tags'=>['negation','transition'],'text'=>'The morning was hectic, but I am not stressed anymore. I feel settled and at ease.','notes'=>'Transition from stress to calm.'],

    ['id'=>'neutral-en-1','emotion'=>'Neutral','language'=>'English','tags'=>['factual','routine'],'text'=>'I went to the library at three, returned two books, and borrowed one about gardening.','notes'=>'Factual activity without affect.'],
    ['id'=>'neutral-tl-2','emotion'=>'Neutral','language'=>'Tagalog','tags'=>['factual','routine'],'text'=>'Naglinis ako ng mesa, nag-ayos ng mga papel, at inilagay ang basura sa labas.','notes'=>'Neutral list of tasks.'],
    ['id'=>'neutral-tg-3','emotion'=>'Neutral','language'=>'Taglish','tags'=>['routine','taglish'],'text'=>'May class ako at 9 AM, then lunch sa canteen, tapos uwi after the last subject.','notes'=>'Neutral Taglish schedule.'],
    ['id'=>'neutral-en-4','emotion'=>'Neutral','language'=>'English','tags'=>['past-current','emotion-mention'],'text'=>'Yesterday’s article discussed anger and happiness. Today I copied its main points into my notes.','notes'=>'Emotion words are topics, not current feelings.'],
];
