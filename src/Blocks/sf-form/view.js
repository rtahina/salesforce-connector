const rtscForm = document.querySelector( 'form.rtsc__inner__form' );
if ( rtscForm ) {
	rtscForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        // Check for an email field
        const rtscEmailFields = rtscForm.querySelectorAll('input[type="email"]');
        if (rtscEmailFields.length === 0) {
            alert('This form needs one email address field.');
            return;
        } else if (rtscEmailFields.length > 1) {
            alert('This form can process only one email address field.');
            return;
        }

        // Process form
        const rtscFormData = new FormData(rtscForm);
        rtscFormData.append('action', 'update_sf_contact');
        const rtscFormProps = Object.fromEntries(rtscFormData);
        console.log(rtscFormProps);
        // Send directly via Fetch API
        const response = await fetch('/submit-endpoint', {
            method: 'POST',
            body: formData
        });
    });
}
